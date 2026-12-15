<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;

class DatabaseSnapshotService
{
    public function create(string $destination): array
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('بکاپ خودکار دیتابیس فقط برای MySQL/MariaDB فعال است.');
        }

        $directory = dirname($destination);
        if (! is_dir($directory) && ! mkdir($directory, 0770, true) && ! is_dir($directory)) {
            throw new RuntimeException('پوشهٔ بکاپ دیتابیس قابل ساخت نیست.');
        }

        $stream = gzopen($destination, 'wb9');
        if ($stream === false) {
            throw new RuntimeException('فایل بکاپ دیتابیس قابل ایجاد نیست.');
        }

        $pdo = $connection->getPdo();
        $tables = [];
        $views = [];
        $rows = 0;

        try {
            $this->write($stream, '-- ENSHA DATABASE SNAPSHOT V1');
            $this->write($stream, base64_encode('SET FOREIGN_KEY_CHECKS=0'));

            foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $entry) {
                if ($entry[1] === 'VIEW') {
                    $views[] = $entry[0];
                } else {
                    $tables[] = $entry[0];
                }
            }

            foreach ($tables as $table) {
                $quotedTable = $this->identifier($table);
                $create = $pdo->query("SHOW CREATE TABLE {$quotedTable}")->fetch(PDO::FETCH_NUM)[1] ?? null;
                if (! $create) {
                    throw new RuntimeException("ساختار جدول {$table} خوانده نشد.");
                }
                $this->write($stream, base64_encode($create));

                $statement = $pdo->query("SELECT * FROM {$quotedTable}");
                while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
                    $columns = implode(', ', array_map(fn ($column) => $this->identifier($column), array_keys($row)));
                    $values = implode(', ', array_map(fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), array_values($row)));
                    $this->write($stream, base64_encode("INSERT INTO {$quotedTable} ({$columns}) VALUES ({$values})"));
                    $rows++;
                }
            }

            foreach ($views as $view) {
                $create = $pdo->query('SHOW CREATE VIEW '.$this->identifier($view))->fetch(PDO::FETCH_NUM)[1] ?? null;
                if ($create) {
                    $create = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s+/i', '', $create);
                    $this->write($stream, base64_encode($create));
                }
            }

            $this->write($stream, base64_encode('SET FOREIGN_KEY_CHECKS=1'));
        } finally {
            gzclose($stream);
        }

        if (! is_file($destination) || filesize($destination) < 32) {
            throw new RuntimeException('بکاپ دیتابیس ناقص است.');
        }

        return ['tables' => count($tables), 'views' => count($views), 'rows' => $rows, 'bytes' => filesize($destination)];
    }

    public function restore(string $source): void
    {
        if (! is_file($source)) {
            throw new RuntimeException('فایل بکاپ دیتابیس پیدا نشد.');
        }

        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('بازیابی خودکار دیتابیس فقط برای MySQL/MariaDB فعال است.');
        }

        $pdo = $connection->getPdo();
        $stream = gzopen($source, 'rb');
        if ($stream === false) {
            throw new RuntimeException('فایل بکاپ دیتابیس خوانده نشد.');
        }

        $previousSqlMode = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();

        try {
            $header = trim((string) gzgets($stream));
            if ($header !== '-- ENSHA DATABASE SNAPSHOT V1') {
                throw new RuntimeException('قالب فایل بکاپ دیتابیس معتبر نیست.');
            }

            // Legacy tables can contain zero timestamp defaults that strict modern
            // MariaDB/MySQL modes reject while replaying an otherwise valid backup.
            $pdo->exec("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO'");
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            $objects = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
            foreach ($objects as $entry) {
                if ($entry[1] === 'VIEW') {
                    $pdo->exec('DROP VIEW IF EXISTS '.$this->identifier($entry[0]));
                }
            }
            foreach (array_reverse($objects) as $entry) {
                if ($entry[1] !== 'VIEW') {
                    $pdo->exec('DROP TABLE IF EXISTS '.$this->identifier($entry[0]));
                }
            }

            while (! gzeof($stream)) {
                $line = trim((string) gzgets($stream));
                if ($line === '') {
                    continue;
                }
                $sql = base64_decode($line, true);
                if ($sql === false) {
                    throw new RuntimeException('یک رکورد بکاپ دیتابیس آسیب دیده است.');
                }
                $pdo->exec($sql);
            }
        } catch (Throwable $exception) {
            throw new RuntimeException('بازیابی دیتابیس ناموفق بود: '.$exception->getMessage(), 0, $exception);
        } finally {
            try {
                $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
                $pdo->exec('SET SESSION sql_mode='.$pdo->quote($previousSqlMode));
            } catch (Throwable) {
                // The original exception is more useful.
            }
            gzclose($stream);
        }
    }

    /** @param resource $stream */
    private function write($stream, string $line): void
    {
        if (gzwrite($stream, $line."\n") === false) {
            throw new RuntimeException('نوشتن فایل بکاپ دیتابیس ناموفق بود.');
        }
    }

    private function identifier(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }
}

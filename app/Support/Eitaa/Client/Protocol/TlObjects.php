<?php

declare(strict_types=1);

namespace Ostaddehdari\EitaaClient\Protocol;

use UnexpectedValueException;

final class TlObjects
{
    private const VECTOR = 0x1cb5c415;
    private array $schema;
    private int $remaining = 30_000;

    public function __construct()
    {
        $this->schema = json_decode(file_get_contents(__DIR__ . '/objects.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function read(string $response, string $expected): array
    {
        [$id, $reader] = TlPacket::response($response);
        $result = $this->object($reader, $id, $expected, 0);
        $reader->finish();

        return $result;
    }

    private function object(TlReader $reader, int $id, string $expected, int $depth): array
    {
        if ($depth >= 32 || --$this->remaining < 0) {
            throw new UnexpectedValueException('Eitaa object nesting or size exceeded.');
        }

        [$name, $type, $fields] = $this->schema[$id] ?? [null, null, null];
        if ($name === null || ($expected !== 'Object' && $type !== $expected)) {
            throw new UnexpectedValueException('Unsupported Eitaa response constructor ' . $id . ' for ' . $expected . '.');
        }

        $object = ['_' => $name];
        foreach ($fields as [$field, $kind]) {
            if (str_contains($kind, '?')) {
                [$mask, $kind] = explode('?', $kind, 2);
                [$flags, $bit] = explode('.', $mask, 2);
                if ((($object[$flags] ?? 0) & (1 << (int) $bit)) === 0) {
                    continue;
                }
            }
            $object[$field] = $this->field($reader, $kind, $depth);
        }

        return $object;
    }

    private function field(TlReader $reader, string $kind, int $depth): mixed
    {
        if (preg_match('/\A([Vv])ector<(.+)>\z/', $kind, $parts) === 1) {
            if ($parts[1] === 'V' && $reader->int() !== self::VECTOR) {
                throw new UnexpectedValueException('Invalid Eitaa vector header.');
            }
            $length = $reader->int();
            if ($length < 0 || $length > 10_000 || ($this->remaining -= $length) < 0) {
                throw new UnexpectedValueException('Eitaa vector exceeds the size limit.');
            }

            $items = [];
            for ($index = 0; $index < $length; ++$index) {
                $items[] = $this->field($reader, $parts[2], $depth + 1);
            }

            return $items;
        }

        return match ($kind) {
            'int', '#' => $reader->int(),
            'long' => $reader->long(),
            'double' => $reader->double(),
            'string', 'bytes' => $reader->bytes(),
            'int128' => $reader->raw(16),
            'int256' => $reader->raw(32),
            'int512' => $reader->raw(64),
            'true' => true,
            'Bool' => match ($reader->int()) {
                -1720552011 => true,
                -1132882121 => false,
                default => throw new UnexpectedValueException('Invalid Eitaa boolean.'),
            },
            default => $this->object($reader, $reader->int(), $kind, $depth + 1),
        };
    }
}

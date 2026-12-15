<?php
namespace App\Voip;

final class SmartCommands
{
    private static function audio(string $file): string
    {
        if (!preg_match('/^[a-z0-9_-]+$/', $file)) throw new \InvalidArgumentException('Invalid announcement');
        return "PlayAnnouncement ('{$file}');";
    }
    private static function exitCase(string $case): string
    {
        if (!preg_match('/^[a-z0-9_-]+$/', $case)) throw new \InvalidArgumentException('Invalid exit case');
        return "Exit ('{$case}');";
    }
    public static function playAndExit(string $file, string $case = 'end'): array
    {
        return ['ok' => '1', 'commands' => self::audio($file).' '.self::exitCase($case)];
    }
    public static function routeTo(string $extension): array
    {
        if (!preg_match('/^[0-9]{1,8}$/', $extension)) throw new \InvalidArgumentException('Unsafe SIP extension');
        // 'connect' must be wired to the correct dialplan component in Simotel.
        return ['ok' => '1', 'commands' => self::audio('ensha-connected')." SetExten ('{$extension}'); ".self::exitCase('connect')];
    }
}

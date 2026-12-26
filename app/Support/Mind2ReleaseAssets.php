<?php

namespace App\Support;

/**
 * The DirectAdmin updater copies public/assets and resources, not storage or
 * public/mind2-build. Staged releases use these managed directories, while
 * existing manual installs and CI retain the original locations.
 */
final class Mind2ReleaseAssets
{
    private static function matchesInstalledVersion(string $marker): bool
    {
        $versionFile = base_path('VERSION');
        return is_file($marker) && is_file($versionFile)
            && trim((string) file_get_contents($marker)) === trim((string) file_get_contents($versionFile));
    }

    public static function buildDirectory(): string
    {
        $managed = 'assets/mind2-build';
        if (self::matchesInstalledVersion(public_path($managed.'/release-version.txt'))
            && is_file(public_path($managed.'/manifest.json'))) {
            return $managed;
        }

        return 'mind2-build';
    }

    public static function runtimeTemplate(): string
    {
        $managed = resource_path('mind2-builder/runtime-template.zip');
        if (self::matchesInstalledVersion(resource_path('mind2-builder/runtime-template.version'))
            && is_file($managed)) {
            return $managed;
        }

        return storage_path('app/private/mind2-standalone-template.zip');
    }
}

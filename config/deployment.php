<?php

return [
    /*
    | DirectAdmin Git must publish the selected branch into this directory.
    | It must be outside the live Laravel application directory.
    */
    'source_path' => env('DEPLOY_SOURCE_PATH', dirname(base_path()).'/git/min2markaz'),

    'backup_path' => env('DEPLOY_BACKUP_PATH', storage_path('app/deployment/backups')),
    'max_backups' => (int) env('DEPLOY_MAX_BACKUPS', 5),
    'php_cli' => env('DEPLOY_PHP_CLI', '/usr/local/php83/bin/php'),

    // Composer cannot be run from PHP on this host. Dependency changes are blocked.
    'allow_composer_lock_changes' => false,

    'managed_paths' => [
        'app',
        'bootstrap/app.php',
        'bootstrap/providers.php',
        'config',
        'database/migrations',
        'resources',
        'routes',
        'public/assets',
        'public/css',
        'public/js',
        'public/vendor',
        'composer.json',
        'composer.lock',
        'VERSION',
    ],
];

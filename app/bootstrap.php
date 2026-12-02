<?php

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'FirmFlow\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__.'/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

date_default_timezone_set('UTC');

$configFile = getenv('FIRMFLOW_CONFIG_FILE') ?: dirname(__DIR__).'/config.php';
$config = is_file($configFile) ? require $configFile : [];

return array_replace(require dirname(__DIR__).'/config.example.php', $config);

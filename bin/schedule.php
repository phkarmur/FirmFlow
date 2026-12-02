<?php

declare(strict_types=1);

use FirmFlow\Database;
use FirmFlow\Scheduler;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$config = require dirname(__DIR__).'/app/bootstrap.php';
try {
    $scheduler = new Scheduler(Database::connect($config), $config);
    $now = new DateTimeImmutable();
    if (isset($argv[1])) {
        $scheduler->run($argv[1], $now);
    } else {
        $result = $scheduler->tick($now);
        if ($result['failed']) {
            exit(1);
        }
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'FirmFlow schedule failed: '.$error->getMessage().PHP_EOL);
    exit(1);
}

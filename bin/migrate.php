<?php

declare(strict_types=1);

use FirmFlow\Database;
use FirmFlow\Migrations;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__).'/app/bootstrap.php';
try {
    $applied = Migrations::run(Database::connect($config));
    fwrite(STDOUT, $applied ? 'Applied: '.implode(', ', $applied).PHP_EOL : 'Database is up to date.'.PHP_EOL);
} catch (Throwable $error) {
    fwrite(STDERR, 'Migration failed: '.$error->getMessage().PHP_EOL);
    exit(1);
}

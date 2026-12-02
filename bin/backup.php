<?php

declare(strict_types=1);

use FirmFlow\Database;
use FirmFlow\PracticeArchive;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$config = require dirname(__DIR__).'/app/bootstrap.php';
try {
    $action = $argv[1] ?? 'create';
    if ($action === 'verify' && count($argv) === 3) {
        PracticeArchive::verify($argv[2]);
        fwrite(STDOUT, "Backup checksums verified.\n");
    } elseif ($action === 'create' && count($argv) <= 2) {
        $archive = new PracticeArchive(Database::connect($config), $config);
        fwrite(STDOUT, 'Backup written: '.$archive->create().PHP_EOL);
    } elseif ($action === 'restore' && count($argv) === 4 && $argv[3] === '--yes') {
        $archive = new PracticeArchive(Database::connect($config), $config);
        $archive->restore($argv[2]);
        fwrite(STDOUT, "Backup restored into the configured empty MySQL database and media directories.\n");
    } else {
        throw new InvalidArgumentException('Usage: php bin/backup.php [create | verify ARCHIVE | restore ARCHIVE --yes]');
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}

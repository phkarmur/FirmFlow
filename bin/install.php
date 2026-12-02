<?php

declare(strict_types=1);

use FirmFlow\Database;
use FirmFlow\Install;
use FirmFlow\Passwords;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (count($argv) !== 4 || stream_isatty(STDIN)) {
    fwrite(STDERR, "Usage: pipe the owner password to php bin/install.php 'Firm name' 'Owner name' 'owner@example.com'.\n");
    exit(1);
}

$config = require dirname(__DIR__).'/app/bootstrap.php';
[, $firm, $owner, $email] = array_map('trim', $argv);
$email = mb_strtolower($email);
$password = rtrim(stream_get_contents(STDIN, 4098), "\r\n");
if ($firm === '' || mb_strlen($firm) > 255 || $owner === '' || mb_strlen($owner) > 150
    || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Enter a firm name, owner name, and valid email address.\n");
    exit(1);
}
if ($errors = Passwords::errors($password, $email)) {
    fwrite(STDERR, implode(PHP_EOL, $errors).PHP_EOL);
    exit(1);
}
try {
    $userId = Install::run(Database::connect($config), $firm, $owner, $email, $password);
    fwrite(STDOUT, "FirmFlow initialized. Owner ID: {$userId}\n");
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, "Setup failed. Check the MySQL connection, DDL permissions, and schema.\n".$error->getMessage().PHP_EOL);
    exit(1);
}

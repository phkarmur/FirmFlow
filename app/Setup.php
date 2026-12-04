<?php

declare(strict_types=1);

namespace FirmFlow;

use Throwable;

/**
 * Browser setup for hosts without a terminal: checks the server, then runs the same
 * installer as bin/install.php. It answers only while the database has no tables, and
 * the form must repeat the database password from config.php, which only the site
 * owner knows.
 */
final class Setup
{
    private const EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'zip', 'zlib', 'simplexml', 'fileinfo', 'gd'];

    public static function handle(array $config, Http $http, string $method): never
    {
        $db = null;
        $checks = self::checks($config, $db);
        if ($db && $db->query('SHOW FULL TABLES')->fetch() !== false) {
            Http::fail(404, 'Not found.');
        }
        $ready = !in_array(false, array_column($checks, 'ok'), true);
        $http->startSession();
        $errors = [];
        $input = ['firm' => '', 'owner' => '', 'email' => ''];
        if ($method === 'POST' && $ready) {
            $http->verifyCsrf($_POST, false);
            foreach (array_keys($input) as $field) {
                $input[$field] = trim((string) ($_POST[$field] ?? ''));
            }
            $input['email'] = mb_strtolower($input['email']);
            $password = (string) ($_POST['password'] ?? '');
            if (!hash_equals((string) $config['password'], (string) ($_POST['database_password'] ?? ''))) {
                $errors[] = 'The database password does not match the one in config.php.';
            }
            if ($input['firm'] === '' || mb_strlen($input['firm']) > 255 || $input['owner'] === '' || mb_strlen($input['owner']) > 150
                || strlen($input['email']) > 254 || !filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Enter a firm name, owner name, and valid email address.';
            }
            if ($password !== (string) ($_POST['password_confirmation'] ?? '')) {
                $errors[] = 'The two passwords do not match.';
            }
            $errors = [...$errors, ...Passwords::errors($password, $input['email'])];
            if (!$errors) {
                try {
                    Install::run($db, $input['firm'], $input['owner'], $input['email'], $password);
                    $http->redirect('/login', 303);
                } catch (Throwable $error) {
                    error_log('FirmFlow setup failed: '.$error->getMessage());
                    $errors[] = 'Setup failed and the database was left empty. '.$error->getMessage();
                }
            }
        }
        $title = 'Setup';
        http_response_code($ready ? 200 : 503);
        require dirname(__DIR__).'/views/setup.php';
        exit;
    }

    /** @return list<array{label: string, ok: bool, detail: string}> */
    private static function checks(array $config, ?\PDO &$db): array
    {
        $checks = [];
        $add = static function (string $label, bool $ok, string $detail = '') use (&$checks): void {
            $checks[] = ['label' => $label, 'ok' => $ok, 'detail' => $detail];
        };
        $add('PHP 8.4 or newer', PHP_VERSION_ID >= 80400, 'This server runs PHP '.PHP_VERSION.'.');
        $missing = array_values(array_filter(self::EXTENSIONS, static fn (string $name): bool => !extension_loaded($name)));
        $add('PHP extensions', !$missing, $missing ? 'Enable: '.implode(', ', $missing).'.' : implode(', ', self::EXTENSIONS));
        $add('Argon2id password hashing', defined('PASSWORD_ARGON2ID'), defined('PASSWORD_ARGON2ID') ? '' : 'Enable the sodium extension, or ask the host for PHP with Argon2.');
        $add('config.php', is_file(dirname(__DIR__).'/config.php'), 'Copy config.example.php to config.php and fill it in.');
        $add('pan_key in config.php', (bool) preg_match('/\A[0-9a-f]{64}\z/i', (string) $config['pan_key']), 'Must be 64 hexadecimal characters.');
        $host = parse_url((string) $config['app_url'], PHP_URL_HOST);
        $current = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
        $add('app_url in config.php', is_string($host) && strtolower($host) === $current, 'Set it to the address of this site, for example https://'.$current.'.');
        foreach (['private_storage' => 'Private storage folder', 'public_media' => 'Public media folder'] as $key => $label) {
            $root = (string) $config[$key];
            $add($label, (is_dir($root) || @mkdir($root, 0700, true)) && is_writable($root), 'Must exist and be writable: '.$root);
        }
        try {
            $db = Database::connect($config);
            $version = (string) $db->query('SELECT VERSION()')->fetchColumn();
            $maria = Database::isMariaDb($db);
            $number = (float) $version;
            $add('Database connection', true, ($maria ? '' : 'MySQL ').$version);
            $add('Database version', $maria ? $number >= 10.6 : $number >= 8.0, 'Needs MySQL 8.0 or newer, or MariaDB 10.6 or newer.');
        } catch (Throwable $error) {
            $db = null;
            $add('Database connection', false, 'Could not connect. Check host, database, user and password in config.php. ('.$error->getCode().')');
        }

        return $checks;
    }
}

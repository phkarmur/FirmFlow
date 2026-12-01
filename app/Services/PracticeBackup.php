<?php

namespace App\Services;

use FilesystemIterator;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

final class PracticeBackup
{
    public function create(string $directory): string
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('This backup command requires MySQL.');
        }
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create the backup directory.');
        }
        $target = $directory.'/firmflow-'.now('UTC')->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.zip';
        $credentials = tempnam($directory, '.mysql-');
        $database = tempnam($directory, '.database-');
        $archive = tempnam($directory, '.backup-');
        $zip = new ZipArchive;
        $opened = false;
        try {
            if ($credentials === false || $database === false || $archive === false) {
                throw new RuntimeException('Could not allocate private backup files.');
            }

            $this->writeClientOptions($connection, $credentials);
            $process = new Process([
                config('firmflow.backup.mysqldump'), '--defaults-file='.$credentials,
                $connection->getConfig('unix_socket') ? '--protocol=SOCKET' : '--protocol=TCP',
                '--single-transaction', '--quick', '--skip-add-drop-table', '--no-tablespaces', '--set-gtid-purged=OFF',
                '--default-character-set=utf8mb4', '--result-file='.$database, '--', $connection->getDatabaseName(),
            ]);
            $process->setTimeout(1800);
            $process->run();
            if (! $process->isSuccessful()) {
                throw new RuntimeException('MySQL dump failed. Check the client binary, connection and backup privileges.');
            }

            if ($zip->open($archive, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not open the backup archive.');
            }
            $opened = true;
            $files = ['database.sql' => $database];
            foreach (['public', 'local'] as $disk) {
                $root = config('filesystems.disks.'.$disk.'.root');
                if (! is_dir($root)) {
                    continue;
                }
                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
                foreach ($iterator as $file) {
                    if ($file->isFile() && ! $file->isLink()) {
                        $path = $file->getPathname();
                        $files['media/'.$disk.'/'.substr($path, strlen($root) + 1)] = $path;
                    }
                }
            }

            $checksums = [];
            foreach ($files as $name => $path) {
                $checksums[$name] = hash_file('sha256', $path);
                if ($checksums[$name] === false || ! $zip->addFile($path, $name)) {
                    throw new RuntimeException('Could not add a backup entry.');
                }
            }
            $manifest = ['version' => 1, 'created_at' => now('UTC')->toIso8601String(), 'files' => $checksums];
            if (! $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR)) || ! $zip->close()) {
                throw new RuntimeException('Could not finish the backup archive.');
            }
            $opened = false;
            if (! chmod($archive, 0600)) {
                throw new RuntimeException('Could not restrict backup file permissions.');
            }
            $this->verify($archive);
            if (! rename($archive, $target)) {
                throw new RuntimeException('Could not publish the backup archive.');
            }

            return $target;
        } finally {
            if ($opened) {
                $zip->close();
            }
            foreach ([$credentials, $database, $archive] as $temporary) {
                if ($temporary && is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }

    public function retain(string $directory, int $keep): void
    {
        $archives = [];
        foreach (new FilesystemIterator($directory) as $file) {
            if ($file->isFile() && ! $file->isLink() && preg_match('/^firmflow-\d{8}-\d{6}-[a-f0-9]{8}\.zip$/D', $file->getFilename())) {
                $archives[] = $file->getPathname();
            }
        }
        rsort($archives, SORT_STRING);
        $remaining = $keep;
        foreach ($archives as $archive) {
            try {
                $this->verify($archive);
            } catch (RuntimeException) {
                continue;
            }
            if ($remaining-- > 0) {
                continue;
            }
            if (! unlink($archive)) {
                throw new RuntimeException('The backup was created but retention pruning failed.');
            }
        }
    }

    public function verify(string $archive): void
    {
        [$zip] = $this->openVerifiedArchive($archive);
        $zip->close();
    }

    public function restore(string $archive, string $publicMedia, string $privateMedia): void
    {
        [$zip, $entries] = $this->openVerifiedArchive($archive);
        $credentials = null;
        $database = null;
        try {
            $public = $this->emptyMediaRoot($publicMedia);
            $private = $this->emptyMediaRoot($privateMedia);
            if ($public === $private || str_starts_with($public.'/', $private.'/') || str_starts_with($private.'/', $public.'/')) {
                throw new RuntimeException('Use separate public and private media directories.');
            }

            $connection = DB::connection();
            if ($connection->getDriverName() !== 'mysql') {
                throw new RuntimeException('This restore command requires MySQL.');
            }
            $tables = $connection->select('SHOW FULL TABLES');
            $schemaObjects = $connection->selectOne(
                'SELECT (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = DATABASE()) + '
                .'(SELECT COUNT(*) FROM information_schema.events WHERE event_schema = DATABASE()) AS total',
            );
            if ($tables !== [] || (int) $schemaObjects->total > 0) {
                throw new RuntimeException('The restore target database must be empty.');
            }

            $credentials = tempnam(sys_get_temp_dir(), 'firmflow-restore-');
            if ($credentials === false) {
                throw new RuntimeException('Could not allocate private MySQL client options.');
            }
            $this->writeClientOptions($connection, $credentials);
            $database = $zip->getStream('database.sql');
            $process = new Process([
                config('firmflow.backup.mysql'), '--defaults-file='.$credentials,
                $connection->getConfig('unix_socket') ? '--protocol=SOCKET' : '--protocol=TCP',
                '--binary-mode', '--local-infile=0', '--default-character-set=utf8mb4', '--', $connection->getDatabaseName(),
            ]);
            $process->setInput($database);
            $process->setTimeout(1800);
            $process->run();
            if (! $process->isSuccessful()) {
                throw new RuntimeException('MySQL import failed. Check the client binary and restore privileges, then start with a fresh empty database.');
            }

            foreach ($entries as $name) {
                if (str_starts_with($name, 'media/')) {
                    [, $disk, $relative] = explode('/', $name, 3);
                    $this->restoreFile($zip, $name, $disk === 'public' ? $public : $private, $relative);
                }
            }
        } finally {
            if (is_resource($database)) {
                fclose($database);
            }
            if ($credentials) {
                unlink($credentials);
            }
            $zip->close();
        }
    }

    private function emptyMediaRoot(string $path): string
    {
        $root = realpath($path);
        if ($root === false || ! is_dir($root) || ! is_writable($root) || (new FilesystemIterator($root))->valid()) {
            throw new RuntimeException('Both restore media roots must be writable, empty directories.');
        }

        return $root;
    }

    private function restoreFile(ZipArchive $zip, string $entry, string $root, string $relative): void
    {
        $destination = $root.'/'.$relative;
        $directory = dirname($destination);
        File::ensureDirectoryExists($directory, 0700);
        $resolved = realpath($directory);
        if ($resolved !== $directory) {
            throw new RuntimeException('A destination media directory changed during the restore.');
        }

        $source = $zip->getStream($entry);
        $target = fopen($destination, 'xb');
        try {
            if (! is_resource($source) || ! is_resource($target) || ! chmod($destination, 0600)
                || stream_copy_to_stream($source, $target) !== $zip->statName($entry)['size'] || ! fflush($target)) {
                throw new RuntimeException('A backup file could not be restored. Retry with fresh targets.');
            }
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($target)) {
                fclose($target);
            }
        }
    }

    private function writeClientOptions(Connection $connection, string $file): void
    {
        $options = "[client]\n";
        foreach (['host', 'port', 'username', 'password', 'unix_socket'] as $key) {
            if ($key === 'host' && $connection->getConfig('unix_socket')) {
                continue;
            }
            $value = $connection->getConfig($key);
            if ($value === null || $value === '') {
                continue;
            }
            $name = match ($key) {
                'username' => 'user',
                'unix_socket' => 'socket',
                default => $key,
            };
            $escaped = strtr((string) $value, ['\\' => '\\\\', '"' => '\"', "\n" => '\n', "\r" => '\r', "\t" => '\t']);
            $options .= $name.'="'.$escaped."\"\n";
        }
        if (file_put_contents($file, $options) === false) {
            throw new RuntimeException('Could not write the temporary MySQL client options.');
        }
    }

    private function openVerifiedArchive(string $archive): array
    {
        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('Could not read the backup archive.');
        }
        try {
            $manifest = json_decode($zip->getFromName('manifest.json', 10485760) ?: '', true);
            if (($manifest['version'] ?? null) !== 1 || ! is_array($manifest['files'] ?? null) || ! isset($manifest['files']['database.sql'])
                || $zip->numFiles !== count($manifest['files']) + 1) {
                throw new RuntimeException('The backup manifest is invalid.');
            }
            foreach ($manifest['files'] as $name => $digest) {
                if (($name !== 'database.sql' && ! preg_match('~^media/(public|local)/[^/].*$~D', $name))
                    || str_contains($name, '\\') || str_contains($name, '//') || str_ends_with($name, '/') || preg_match('~(^|/)\.\.?(/|$)~', $name) || ! is_string($digest)) {
                    throw new RuntimeException('An archive entry has an invalid name or hash.');
                }
                $stream = $zip->getStream($name);
                if (! is_resource($stream)) {
                    throw new RuntimeException('An archive entry is missing.');
                }
                $context = hash_init('sha256');
                hash_update_stream($context, $stream);
                fclose($stream);
                if (! hash_equals($digest, hash_final($context))) {
                    throw new RuntimeException('An archive entry failed its checksum.');
                }
            }

            return [$zip, array_keys($manifest['files'])];
        } catch (Throwable $error) {
            $zip->close();
            throw $error;
        }
    }
}

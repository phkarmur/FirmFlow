<?php

declare(strict_types=1);

namespace FirmFlow;

use FilesystemIterator;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

final class PracticeArchive
{
    private readonly string $schema;
    private readonly array $tables;

    public function __construct(private readonly PDO $db, private readonly array $config)
    {
        $this->schema = file_get_contents(dirname(__DIR__).'/database/schema.sql');
        preg_match_all('/^CREATE TABLE `([a-z0-9_]+)`/m', $this->schema, $matches);
        $this->tables = $matches[1];
    }

    public function create(): string
    {
        $directory = $this->config['backup_directory'];
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the backup directory.');
        }
        $this->validateRoots([$this->config['private_storage'], $this->config['public_media']], $directory);
        $lock = $this->lock();
        $archive = tempnam($directory, '.backup-');
        $database = tempnam($directory, '.database-');
        $zip = new ZipArchive();
        $opened = false;
        try {
            if (!$archive || !$database || $zip->open($archive, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not open the backup archive.');
            }
            $opened = true;
            $this->snapshot($database);
            $files = ['database.ndjson' => $database];
            foreach (['public' => $this->config['public_media'], 'local' => $this->config['private_storage']] as $disk => $root) {
                $root = rtrim($root, DIRECTORY_SEPARATOR);
                if (!is_dir($root)) {
                    continue;
                }
                $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
                foreach ($items as $file) {
                    if ($file->isFile() && !$file->isLink()) {
                        $path = $file->getPathname();
                        $files['media/'.$disk.'/'.substr($path, strlen($root) + 1)] = $path;
                    }
                }
            }
            $manifest = ['version' => 2, 'schema' => hash('sha256', $this->schema), 'created_at' => gmdate(DATE_ATOM), 'files' => []];
            foreach ($files as $name => $file) {
                $manifest['files'][$name] = hash_file('sha256', $file);
                if (!$manifest['files'][$name] || !$zip->addFile($file, $name)) {
                    throw new RuntimeException('Could not add a backup entry.');
                }
            }
            if (!$zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR))) {
                throw new RuntimeException('Could not add the backup manifest.');
            }
            $closed = $zip->close();
            $opened = false;
            if (!$closed || !chmod($archive, 0600)) {
                throw new RuntimeException('Could not finish the backup archive.');
            }
            self::verify($archive);
            $path = $directory.'/firmflow-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.zip';
            if (!rename($archive, $path)) {
                throw new RuntimeException('Could not publish the backup archive.');
            }
            $this->retain($directory);

            return $path;
        } finally {
            if ($opened) {
                $zip->close();
            }
            foreach ([$archive, $database] as $temp) {
                if ($temp && is_file($temp)) {
                    unlink($temp);
                }
            }
            $this->unlock($lock);
        }
    }

    public static function verify(string $path): void
    {
        [$zip] = self::openVerified($path);
        $zip->close();
    }

    public function restore(string $path): void
    {
        [$zip, $manifest] = self::openVerified($path);
        $roots = ['public' => $this->config['public_media'], 'local' => $this->config['private_storage']];
        $lock = $this->lock();
        $started = false;
        $written = $directories = [];
        try {
            if ($manifest['schema'] !== hash('sha256', $this->schema)) {
                throw new RuntimeException('Restore requires the version of FirmFlow that created this backup.');
            }
            $this->validateRoots($roots, dirname($path));
            foreach ($roots as $root) {
                if (!is_dir($root) || !is_writable($root) || (new FilesystemIterator($root))->valid()) {
                    throw new RuntimeException('Restore requires two existing, empty, writable media directories.');
                }
            }
            if ($this->db->query('SHOW FULL TABLES')->fetch() !== false) {
                throw new RuntimeException('Restore requires a fresh, empty MySQL database.');
            }
            $started = true;
            foreach (preg_split('/;\R/', $this->schema) as $statement) {
                if (trim($statement) !== '') {
                    $this->db->exec(Database::ddl($this->db, $statement));
                }
            }
            $this->db->exec('SET FOREIGN_KEY_CHECKS=0');
            $this->db->beginTransaction();
            $this->restoreRows($zip);
            foreach (array_keys($manifest['files']) as $name) {
                if ($name === 'database.ndjson') {
                    continue;
                }
                [, $disk, $relative] = explode('/', $name, 3);
                $parent = rtrim($roots[$disk], DIRECTORY_SEPARATOR);
                $parts = explode('/', $relative);
                $file = array_pop($parts);
                foreach ($parts as $part) {
                    $parent .= '/'.$part;
                    if (!is_dir($parent)) {
                        if (!mkdir($parent, 0700)) {
                            throw new RuntimeException('Could not create the restored media directory.');
                        }
                        $directories[] = $parent;
                    }
                }
                $target = $parent.'/'.$file;
                $output = fopen($target, 'xb');
                if (!$output) {
                    throw new RuntimeException('Could not open a restored media file.');
                }
                $written[] = $target;
                $input = $zip->getStream($name);
                try {
                    if (!$input || stream_copy_to_stream($input, $output) !== $zip->statName($name)['size'] || !chmod($target, 0600)) {
                        throw new RuntimeException('Could not restore a media file.');
                    }
                } finally {
                    fclose($output);
                    if ($input) {
                        fclose($input);
                    }
                }
            }
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($started) {
                $this->db->exec('SET FOREIGN_KEY_CHECKS=0');
                foreach ($this->tables as $table) {
                    $this->db->exec('DROP TABLE IF EXISTS `'.$table.'`');
                }
                foreach (array_reverse($written) as $file) {
                    unlink($file);
                }
                foreach (array_reverse($directories) as $directory) {
                    rmdir($directory);
                }
            }
            throw $error;
        } finally {
            $this->db->exec('SET FOREIGN_KEY_CHECKS=1');
            $zip->close();
            $this->unlock($lock);
        }
    }

    private function snapshot(string $database): void
    {
        $output = fopen($database, 'wb');
        if (!$output) {
            throw new RuntimeException('Could not open the database snapshot.');
        }
        $this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->db->beginTransaction();
        try {
            foreach ($this->tables as $table) {
                $columns = $this->columns($table);
                $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                $rows = $this->db->query('SELECT '.implode(',', array_map(static fn ($column) => '`'.$column.'`', $columns)).' FROM `'.$table.'`');
                try {
                    while (($row = $rows->fetch()) !== false) {
                        $line = json_encode([$table, $row], JSON_THROW_ON_ERROR)."\n";
                        if (fwrite($output, $line) !== strlen($line)) {
                            throw new RuntimeException('Could not write the database snapshot.');
                        }
                    }
                } finally {
                    $rows->closeCursor();
                    $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                }
            }
            $this->db->commit();
        } finally {
            fclose($output);
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
        }
    }

    private function restoreRows(ZipArchive $zip): void
    {
        $input = $zip->getStream('database.ndjson');
        if (!$input) {
            throw new RuntimeException('Could not read the database snapshot.');
        }
        $columns = [];
        foreach ($this->tables as $table) {
            $columns[$table] = $this->columns($table);
        }
        try {
            while (($line = fgets($input)) !== false) {
                [$table, $row] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                if (!isset($columns[$table]) || !is_array($row) || array_keys($row) !== $columns[$table]) {
                    throw new RuntimeException('The archive contains an unexpected table or database column.');
                }
                Database::insert($this->db, $table, $row);
            }
        } finally {
            fclose($input);
        }
    }

    private function columns(string $table): array
    {
        $columns = $this->db->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll();
        return array_column(array_filter($columns, static fn (array $column) => !preg_match('/(?:STORED|VIRTUAL) GENERATED/', $column['Extra'])), 'Field');
    }

    private static function openVerified(string $path): array
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Could not open the FirmFlow archive.');
        }
        try {
            $json = $zip->getFromName('manifest.json', 8 * 1024 * 1024);
            $manifest = json_decode($json ?: '', true);
            if (($manifest['version'] ?? null) !== 2 || !is_string($manifest['schema'] ?? null)
                || !is_array($manifest['files'] ?? null) || !isset($manifest['files']['database.ndjson'])
                || count($manifest['files']) + 1 !== $zip->numFiles) {
                throw new RuntimeException('The archive manifest is missing or invalid.');
            }
            foreach ($manifest['files'] as $name => $checksum) {
                if ($name !== 'database.ndjson' && (!preg_match('~\Amedia/(?:public|local)/.+\z~D', $name)
                    || preg_match('~(?:^|/)\.{1,2}(?:/|$)|//|[\\\\:\x00-\x1F]~', $name))) {
                    throw new RuntimeException('The archive contains an invalid media path.');
                }
                $stream = $zip->getStream($name);
                if (!$stream) {
                    throw new RuntimeException('The archive is missing a listed entry.');
                }
                $digest = hash_init('sha256');
                hash_update_stream($digest, $stream);
                fclose($stream);
                if (!is_string($checksum) || !hash_equals($checksum, hash_final($digest))) {
                    throw new RuntimeException('An archive entry checksum did not match.');
                }
            }

            return [$zip, $manifest];
        } catch (Throwable $error) {
            $zip->close();
            throw $error;
        }
    }

    private function validateRoots(array $roots, string $archiveDirectory): void
    {
        $public = realpath(dirname(__DIR__).'/public').'/';
        $paths = [];
        foreach ([...array_values($roots), $archiveDirectory] as $root) {
            if (is_link($root)) {
                throw new RuntimeException('Choose a real directory for media and backups.');
            }
            $path = realpath($root);
            if ($path === false) {
                continue;
            }
            $path = rtrim($path, DIRECTORY_SEPARATOR).'/';
            if (str_starts_with($path, $public)) {
                throw new RuntimeException('Keep backup archives and media outside the document root.');
            }
            foreach ($paths as $previous) {
                if (str_starts_with($path, $previous) || str_starts_with($previous, $path)) {
                    throw new RuntimeException('Media and backup directories must be separate.');
                }
            }
            $paths[] = $path;
        }
    }

    private function retain(string $directory): void
    {
        $keep = max(0, (int) $this->config['backup_keep']);
        if ($keep === 0) {
            return;
        }
        $archives = glob($directory.'/firmflow-????????-??????-????????.zip');
        rsort($archives, SORT_STRING);
        foreach ($archives as $archive) {
            if (is_link($archive)) {
                continue;
            }
            try {
                self::verify($archive);
            } catch (RuntimeException) {
                continue;
            }
            if ($keep-- <= 0) {
                unlink($archive);
            }
        }
    }

    private function lock(): string
    {
        $lock = 'firmflow-setup-'.substr(hash('sha256', $this->config['database']), 0, 40);
        if ((int) Database::query($this->db, 'SELECT GET_LOCK(?,0)', [$lock])->fetchColumn() !== 1) {
            throw new RuntimeException('Another FirmFlow setup or backup is in progress.');
        }

        return $lock;
    }

    private function unlock(string $lock): void
    {
        Database::query($this->db, 'SELECT RELEASE_LOCK(?)', [$lock]);
    }
}

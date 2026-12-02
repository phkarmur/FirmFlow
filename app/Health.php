<?php

declare(strict_types=1);

namespace FirmFlow;

use Throwable;

final class Health
{
    public static function send(array $config): never
    {
        $checks = [];
        try {
            $checks['database'] = Database::connect($config)->query('SELECT 1')->fetchColumn() ? 'ok' : 'fail';
        } catch (Throwable $error) {
            error_log('FirmFlow health database probe failed: '.$error::class);
            $checks['database'] = 'error (see server log)';
        }
        $checks['storage'] = self::probe($config['public_media']);
        $checks['private_storage'] = self::probe($config['private_storage']);
        $healthy = count(array_unique($checks)) === 1 && $checks['database'] === 'ok';
        $checks['redis'] = 'not used';
        $configured = filter_var($config['from_email'], FILTER_VALIDATE_EMAIL) !== false;
        $checks['smtp'] = $configured ? 'PHP mail configured (delivery unchecked)' : 'not configured';
        if (!$configured) {
            $checks['smtp_warning'] = true;
        }
        header('Cache-Control: no-store');
        Http::json(['status' => $healthy ? 'healthy' : 'unhealthy', 'checks' => $checks, 'timestamp' => microtime(true)], $healthy ? 200 : 503);
    }

    private static function probe(string $root): string
    {
        if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
            return 'fail';
        }
        $path = rtrim($root, '/').'/healthz-'.Database::uuid().'.txt';
        $file = @fopen($path, 'xb');
        if (!$file) {
            return 'fail';
        }
        $ok = fwrite($file, 'ok') === 2 && fflush($file);
        fclose($file);

        return @unlink($path) && $ok ? 'ok' : 'fail';
    }
}

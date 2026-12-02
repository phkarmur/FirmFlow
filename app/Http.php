<?php

declare(strict_types=1);

namespace FirmFlow;

final class Http
{
    public function __construct(public readonly array $config)
    {
        if (!preg_match('~\A(?:/[A-Za-z0-9_-]+)*\z~', $config['base_path'])) {
            throw new \InvalidArgumentException('The base path must look like /firmflow or be empty.');
        }
    }

    public function url(string $path): string
    {
        return $this->config['base_path'].$path;
    }

    public function startSession(): void
    {
        session_name('firmflow_core');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params($this->cookieOptions() + ['httponly' => true]);
        session_start();
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        header('Cache-Control: no-store');
    }

    public function token(): string
    {
        return $_SESSION['csrf'];
    }

    public function csrfCookie(): void
    {
        setcookie('csrftoken', $this->token(), $this->cookieOptions() + ['httponly' => false]);
    }

    private function cookieOptions(): array
    {
        return [
            'path' => $this->url('/'),
            'secure' => $this->config['secure_cookies'],
            'samesite' => 'Lax',
        ];
    }

    public function data(): array
    {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        if ($type === 'application/json') {
            $data = json_decode(file_get_contents('php://input'), true);
            if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
                self::json(['error' => 'Invalid JSON body.'], 400);
            }

            return $data;
        }
        if ($type === 'application/x-www-form-urlencoded' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            parse_str(file_get_contents('php://input'), $data);
            return $data;
        }

        return $_POST;
    }

    public function verifyCsrf(array $data, bool $api): void
    {
        $token = $_SERVER['HTTP_X_CSRFTOKEN'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $data['_token'] ?? null;
        if (is_string($token) && hash_equals($this->token(), $token)) {
            return;
        }
        if ($api) {
            self::json(['detail' => 'CSRF Failed: CSRF token missing or incorrect.'], 403);
        }
        self::fail(419, 'This form has expired. Reload the page and try again.');
    }

    public static function json(array $body, int $status = 200): never
    {
        $encoded = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo $encoded;
        exit;
    }

    public function redirect(string $path, int $status = 302): never
    {
        header('Location: '.$this->url($path), true, $status);
        exit;
    }

    public static function fail(int $status, string $message): never
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
        exit;
    }
}

<?php

declare(strict_types=1);

use FirmFlow\AccountPasswordChanges;
use FirmFlow\AccountPages;
use FirmFlow\Auth;
use FirmFlow\BatchPages;
use FirmFlow\BillingPages;
use FirmFlow\CatalogPages;
use FirmFlow\ClientPages;
use FirmFlow\Clients;
use FirmFlow\Dashboard;
use FirmFlow\Database;
use FirmFlow\Http;
use FirmFlow\FirmSettings;
use FirmFlow\Health;
use FirmFlow\Notifications;
use FirmFlow\OperationsPages;
use FirmFlow\PersonalWorkspace;
use FirmFlow\Periods;
use FirmFlow\Profile;
use FirmFlow\RegisterPages;
use FirmFlow\ReportPages;
use FirmFlow\Setup;
use FirmFlow\TaskPages;

require dirname(__DIR__).'/app/views.php';

$api = false;
try {
    $config = require dirname(__DIR__).'/app/bootstrap.php';
    $http = new Http($config);
    $raw = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
    $base = $config['base_path'];
    if ($base !== '' && !str_starts_with($raw, $base.'/')) {
        Http::fail(404, 'Not found.');
    }
    $path = rtrim(substr($raw, strlen($base)), '/') ?: '/';
    $api = str_starts_with($path, '/api/');
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    header('X-Content-Type-Options: nosniff');
    header('X-Request-Id: '.Database::uuid());

    if ($method === 'GET' && str_starts_with($path, '/media/firm_logos/')) {
        FirmSettings::serveLogo($config['public_media'], $path);
    }
    if ($method === 'GET' && $path === '/api/schema') {
        header('Content-Type: application/vnd.oai.openapi+json');
        readfile(dirname(__DIR__).'/data/openapi.json');
        exit;
    }
    if ($method === 'GET' && $path === '/api/redoc') {
        $http->redirect('/api/docs', 301);
    }
    if ($method === 'GET' && $path === '/up') {
        Http::json(['status' => 'ok']);
    }
    if ($method === 'GET' && $path === '/healthz') {
        Health::send($config);
    }
    if ($method === 'GET' && $path === '/favicon.ico') {
        http_response_code(204);
        exit;
    }

    if ($path === '/setup' && in_array($method, ['GET', 'POST'], true)) {
        Setup::handle($config, $http, $method);
    }

    $http->startSession();
    if ($method === 'GET' && $path === '/api/docs') {
        require dirname(__DIR__).'/views/api-reference.php';
        exit;
    }

    $db = Database::connect($config);

    $auth = new Auth($db);
    $actor = $auth->actor();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $input = $method === 'GET' ? [] : $http->data();
    if ($method === 'POST' && $path === '/profile' && ($input['_method'] ?? null) === 'PATCH') {
        $method = 'PATCH';
    }
    $public = ['/', '/login', '/forgot-password', '/reset-password', '/api/v1/auth/login',
        '/api/v1/auth/password_reset', '/api/v1/auth/password_reset/confirm'];
    if (!$actor && !in_array($path, $public, true)) {
        if ($api) {
            Http::json(['detail' => 'Authentication credentials were not provided.'], 403);
        }
        $http->redirect('/login');
    }
    if (!empty($actor['must_change_password']) && !in_array($path, [
        '/change-password', '/logout', '/api/v1/auth/login', '/api/v1/auth/me', '/api/v1/auth/logout', '/api/v1/auth/change_password',
    ], true)) {
        if ($api) {
            Http::json(['error' => 'You must set a new password first.', 'code' => 'password_change_required'], 403);
        }
        $http->redirect('/change-password');
    }

    if ($method !== 'GET') {
        $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        $anonymousJsonAuth = !$actor && $method === 'POST' && $type === 'application/json'
            && in_array($path, ['/api/v1/auth/login', '/api/v1/auth/password_reset', '/api/v1/auth/password_reset/confirm'], true)
            && ($origin === '' || $origin === rtrim($config['app_url'], '/'))
            && ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'cross-site';
        if (!$anonymousJsonAuth) {
            $http->verifyCsrf($input, $api);
        }
    }

    $key = $method.' '.$path;
    $firm = $actor ? $auth->firm($actor) : null;
    $errors = [];
    $notice = $_SESSION['notice'] ?? null;
    unset($_SESSION['notice']);
    $view = null;
    switch ($key) {
        case 'POST /login':
        case 'POST /api/v1/auth/login':
            [$status, $errors, $actor] = $auth->login($input, $ip);
            if ($actor) {
                $http->csrfCookie();
                if ($api) {
                    Http::json(['message' => 'Login successful', 'user' => $auth->userResource($actor), 'csrf_token' => $http->token()]);
                }
                $http->redirect($actor['must_change_password'] ? '/change-password' : '/', 303);
            }
            if ($api) {
                Http::json($errors, $status);
            }
            $email = is_string($input['email'] ?? null) ? $input['email'] : '';
            // Render the sign-in form with the submitted email and validation messages.
        case 'GET /login':
            $page = 'login';
            $title = 'Sign in';
            break;

        case 'POST /logout':
        case 'POST /api/v1/auth/logout':
            $auth->logout();
            $http->csrfCookie();
            if ($api) {
                Http::json(['message' => 'Logged out successfully.']);
            }
            $http->redirect('/login', 303);

        case 'GET /api/v1/auth/me':
            $http->csrfCookie();
            Http::json(['user' => $auth->userResource($actor), 'firm' => $auth->firmResource($firm), 'csrf_token' => $http->token()]);

        case 'POST /api/v1/auth/logout_others':
            $ended = $auth->logoutOthers($actor);
            Http::json(['message' => "Signed out on {$ended} other device(s).", 'sessions_ended' => $ended]);

        case 'GET /forgot-password':
        case 'POST /forgot-password':
        case 'POST /api/v1/auth/password_reset':
            $page = 'forgot-password';
            $title = 'Forgot password';
            if ($method === 'POST') {
                $errors = (new AccountPasswordChanges($db, $auth))->requestReset($input, $ip, $http);
                $notice = $errors ? null : AccountPasswordChanges::RESET_NOTICE;
                if ($api) {
                    Http::json($errors ?: ['message' => $notice], $errors ? 400 : 200);
                }
            }
            break;

        case 'GET /reset-password':
        case 'POST /reset-password':
        case 'POST /api/v1/auth/password_reset/confirm':
            $page = 'reset-password';
            $title = 'Reset password';
            header('Referrer-Policy: no-referrer');
            $uid = is_string($input['uid'] ?? $_GET['uid'] ?? null) ? ($input['uid'] ?? $_GET['uid']) : '';
            $resetToken = is_string($input['token'] ?? $_GET['token'] ?? null) ? ($input['token'] ?? $_GET['token']) : '';
            if ($method === 'POST') {
                $errors = (new AccountPasswordChanges($db, $auth))->confirmReset($input);
                $notice = 'Password changed. Sign in with the new password.';
                if ($api) {
                    Http::json($errors ?: ['message' => $notice], $errors ? 400 : 200);
                }
                if (!$errors) {
                    $_SESSION['notice'] = $notice;
                    $http->redirect('/login', 303);
                }
                $notice = null;
            }
            break;

        case 'GET /change-password':
        case 'POST /change-password':
        case 'POST /profile/password':
        case 'POST /api/v1/auth/change_password':
            $page = 'change-password';
            $title = 'Change password';
            if ($method === 'POST') {
                $errors = $path === '/profile/password' && ($input['new_password'] ?? '') !== ($input['password_confirmation'] ?? '')
                    ? ['new_password' => 'The new passwords do not match.']
                    : (new AccountPasswordChanges($db, $auth))->change($actor, $input);
                if ($api) {
                    Http::json($errors ?: ['message' => 'Password changed.'], $errors ? 400 : 200);
                }
                if (!$errors) {
                    $_SESSION['notice'] = 'Password changed.';
                    $http->redirect($path === '/profile/password' ? '/profile' : '/', 303);
                }
                if ($path === '/profile/password') {
                    $title = 'My profile';
                    $view = 'profile';
                    $profile = (new Profile($db))->read($actor);
                }
            }
            break;

        case 'GET /profile':
        case 'PATCH /profile':
        case 'GET /api/v1/auth/profile':
        case 'PATCH /api/v1/auth/profile':
            $title = 'My profile';
            $view = 'profile';
            $handler = new Profile($db);
            try {
                $profile = $method === 'PATCH' ? $handler->update($actor, $input) : $handler->read($actor);
                if ($method === 'PATCH' && !$api) {
                    $_SESSION['notice'] = 'Profile updated.';
                    $http->redirect('/profile', 303);
                }
            } catch (InvalidArgumentException $error) {
                $errors = ['full_name' => $error->getMessage()];
                $profile = $handler->read($actor);
            }
            if ($api) {
                Http::json($errors ?: $profile, $errors ? 400 : 200);
            }
            break;

        case 'GET /':
            header('Vary: Accept');
            if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
                Http::json([
                    'app' => 'FirmFlow — CA Practice Management API', 'version' => '1.0.0', 'status' => 'healthy',
                    'endpoints' => ['docs' => '/api/docs/', 'health' => '/healthz', 'admin' => '/admin/',
                        'auth' => '/api/v1/auth/', 'tasks' => '/api/v1/tasks/', 'clients' => '/api/v1/clients/',
                        'services' => '/api/v1/services/', 'reports' => '/api/v1/reports/'],
                    'frontend_url' => $config['app_url'],
                ]);
            }
            if (!$actor) {
                $http->redirect('/login');
            }
            if (!$firm) {
                Http::fail(403, 'No practice is assigned to this account.');
            }
            $title = 'Dashboard';
            $view = 'dashboard';
            extract((new Dashboard($db))->read($actor, $firm, $_GET), EXTR_SKIP);
            break;

        default:
            if ($path === '/admin' || str_starts_with($path, '/admin/')) {
                (new OperationsPages($db))->render($path, $method, $actor, $firm, $input, $http, $notice);
            }
            if ($method === 'GET' && str_starts_with($path, '/api/v1/reports/')) {
                (new ReportPages($db))->api($path, $actor, $firm, $http);
            }
            if ($method === 'GET' && $path === '/reports') {
                (new ReportPages($db))->render($path, $actor, $firm, $http);
            }
            if ($path === '/api/v1/bulk' || str_starts_with($path, '/api/v1/bulk/')) {
                (new BatchPages($db))->api($path, $method, $actor, $firm, $input, $http);
            }
            if ($method === 'GET' && ($path === '/batches' || str_starts_with($path, '/batches/'))) {
                (new BatchPages($db))->render($path, $actor, $firm, $http);
            }
            if ($path === '/api/v1/accounts' || str_starts_with($path, '/api/v1/accounts/')) {
                (new AccountPages($db))->api($path, $method, $actor, $firm, $input, $http);
            }
            if ($method === 'GET' && (in_array($path, ['/team','/settings'], true) || str_starts_with($path, '/team/'))) {
                (new AccountPages($db))->render($path, $actor, $firm, $http);
            }
            if ($path === '/api/v1/services' || str_starts_with($path, '/api/v1/services/')) {
                (new CatalogPages($db))->api($path, $method, $actor, $firm, $input, $http);
            }
            if ($method === 'GET' && ($path === '/services' || str_starts_with($path, '/services/'))) {
                (new CatalogPages($db))->render($path, $actor, $firm, $http);
            }
            if ($path === '/api/v1/clients' || str_starts_with($path, '/api/v1/clients/')) {
                (new ClientPages($db, new Clients($db, $config['pan_key']), $config['pan_key']))->api($path, $method, $actor, $firm, $input, $http);
            }
            if ($method === 'GET' && ($path === '/clients' || str_starts_with($path, '/clients/'))) {
                (new ClientPages($db, new Clients($db, $config['pan_key']), $config['pan_key']))->render($path, $actor, $firm, $http);
            }
            if ($method === 'GET' && ($path === '/api/v1/periods' || str_starts_with($path, '/api/v1/periods/'))) {
                (new Periods($db))->dispatch($path, $actor, $firm, $http);
            }
            if (preg_match('~\A/api/v1/tasks/(personal-todos|sticky-notes)(?:/([a-f0-9-]{36}))?\z~', $path, $match)) {
                (new PersonalWorkspace($db))->dispatch($match[1], $match[2] ?? null, $method, $actor, $input, $http, $path);
            }
            if ($path === '/api/v1/tasks' || str_starts_with($path, '/api/v1/tasks/')) {
                (new TaskPages($db, $config['pan_key']))->api($path, $method, $actor, $firm, $input, $http);
            }
            if ($method === 'GET' && ($path === '/tasks' || str_starts_with($path, '/tasks/'))) {
                (new TaskPages($db, $config['pan_key']))->render($path, $actor, $firm, $http);
            }
            if ($path === '/api/v1/notifications' || str_starts_with($path, '/api/v1/notifications/')) {
                (new Notifications($db))->dispatch($method, substr($path, strlen('/api/v1/notifications/')), $actor, $firm, $http, $path);
            }
            // Client registers: DSC register and document inward/outward register (RegisterPages handles pages + API).
            if (preg_match('~\A/(?:api/v1/)?registers(?:/|\z)~', $path)) {
                if (!class_exists(RegisterPages::class)) {
                    $api ? Http::json(['detail' => 'This module is still being set up.'], 503) : Http::fail(503, 'This module is still being set up. Try again shortly.');
                }
                (new RegisterPages($db, $config['pan_key']))->handle($path, $method, $actor, $firm, $input, $http);
            }
            // Billing: invoices, receipts and outstanding (BillingPages handles pages + API).
            if (preg_match('~\A/(?:api/v1/)?billing(?:/|\z)~', $path)) {
                if (!class_exists(BillingPages::class)) {
                    $api ? Http::json(['detail' => 'This module is still being set up.'], 503) : Http::fail(503, 'This module is still being set up. Try again shortly.');
                }
                (new BillingPages($db))->handle($path, $method, $actor, $firm, $input, $http);
            }
            if ($api) {
                Http::json(['detail' => 'Not found.'], 404);
            }
            Http::fail(404, 'Not found.');
    }

    require dirname(__DIR__).'/views/'.($view === null ? 'guest' : 'workspace').'.php';
} catch (Throwable $error) {
    error_log('FirmFlow request failed: '.$error::class.' at '.basename($error->getFile()).':'.$error->getLine());
    if ($api) {
        Http::json(['error' => 'An unexpected error occurred.'], 500);
    }
    Http::fail(500, 'An unexpected error occurred.');
}

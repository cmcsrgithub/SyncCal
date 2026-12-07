<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use SyncCal\App;
use SyncCal\Auth;
use SyncCal\Http\Request;
use SyncCal\Http\Response;
use SyncCal\Http\Router;
use SyncCal\View;

App::boot();

// Let PHP's built-in dev server serve real files (widget.js, assets).
if (PHP_SAPI === 'cli-server') {
    $file = SYNCCAL_ROOT . '/public' . parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (is_file($file)) {
        return false;
    }
}

$request = Request::fromGlobals();

if (!App::installed()) {
    // Before setup, derive the base URL from the request so the installer works in sub-folders too.
    App::$config['app_url'] = (static function (): string {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . preg_replace('#/public$#', '', $dir);
    })();
    $request = Request::fromGlobals();
    if ($request->path !== '/install') {
        Response::redirect(url('install'))->send();
        exit;
    }
}

if (!str_starts_with($request->path, '/api/')) {
    Auth::start();
}

$router = new Router();
(require SYNCCAL_ROOT . '/src/routes.php')($router);

try {
    $response = $router->dispatch($request);
} catch (\Throwable $e) {
    log_line('error.log', get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $detail = App::config('debug') ? $e->getMessage() : 'Something went wrong. The error has been logged.';
    $response = str_starts_with($request->path, '/api/')
        ? Response::json(['error' => $detail], 500)
        : new Response(View::render('public/error', ['title' => 'Error', 'message' => $detail]), 500);
}

$response = $response
    ->withHeader('X-Content-Type-Options', 'nosniff')
    ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
if (str_starts_with($request->path, '/admin') || $request->path === '/install') {
    $response = $response->withHeader('X-Frame-Options', 'DENY');
}
$response->send();

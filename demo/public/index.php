<?php

use Illuminate\Http\Request;

if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($path === '/') {
        header('Content-Type: text/html; charset=utf-8');
        readfile(__DIR__.'/index.html');
        return;
    }
    if (in_array($path, ['/app.js', '/style.css'], true)) {
        return false;
    }
    if ($path === '/client.js') {
        header('Content-Type: text/javascript');
        readfile(__DIR__.'/../../client/dist/index.js');
        return;
    }
}

$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Request::capture();
$response = $kernel->handle($request);
$response->headers->set('Cache-Control', 'private, no-store');
$response->send();
$kernel->terminate($request, $response);

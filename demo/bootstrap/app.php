<?php

use App\Note;
use App\NotePolicy;
use App\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\SanctumServiceProvider;

require __DIR__.'/../vendor/autoload.php';

$app = Application::configure(basePath: dirname(__DIR__))
    ->withProviders([SanctumServiceProvider::class])
    ->withRouting(api: __DIR__.'/../routes/api.php')
    ->withMiddleware()
    ->withExceptions(fn (Exceptions $exceptions) => $exceptions->shouldRenderJsonWhen(fn () => true))
    ->create();

$app->afterBootstrapping(LoadConfiguration::class, function ($app) {
    $app['config']->set([
        'app.debug' => false,
        'app.key' => trim(file_get_contents(__DIR__.'/../database/key')),
        'auth.providers.users.model' => User::class,
        'database.default' => 'sqlite',
        'database.connections.sqlite.database' => realpath(__DIR__.'/../database/demo.sqlite'),
        'database.connections.sqlite.url' => null,
        'cache.default' => 'file',
        'session.driver' => 'array',
        'logging.default' => 'single',
        'sanctum.guard' => [],
        'sanctum.expiration' => 60,
    ]);
});
$app->booted(fn () => Gate::policy(Note::class, NotePolicy::class));

return $app;

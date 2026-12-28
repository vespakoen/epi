<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Vespakoen\Epi\EpiController;

require __DIR__.'/../vendor/autoload.php';

class Page extends Model
{
    public $timestamps = false;
    protected $fillable = ['title', 'internal'];
    protected $hidden = ['internal'];

    public function translations()
    {
        return $this->hasMany(Translation::class);
    }
}

class Translation extends Model
{
    public $timestamps = false;
    protected $fillable = ['slug', 'locale'];
}

class PageController extends EpiController
{
    protected string $model = Page::class;
    protected array $filters = ['title', 'translations.slug', 'translations.locale'];
    protected array $sorts = ['title'];
    protected array $includes = ['translations'];

    protected function rules(Request $request, ?Model $record): array
    {
        return ['title' => 'required|string|max:80'];
    }
}

$base = sys_get_temp_dir().'/epi-'.bin2hex(random_bytes(5));
mkdir($base.'/bootstrap/cache', 0700, true);
$app = Application::configure(basePath: $base)
    ->withMiddleware()->withExceptions()->create();
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('/'));
$kernel->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
    'app.debug' => true, 'auth.defaults.guard' => 'web', 'session.driver' => 'array']);
Schema::create('pages', function ($table) {
    $table->id();
    $table->string('title');
    $table->string('internal')->nullable();
});
Schema::create('translations', function ($table) {
    $table->id();
    $table->foreignId('page_id');
    $table->string('slug');
    $table->string('locale');
});
Route::apiResource('pages', PageController::class);
$allow = true;
Gate::before(function (?object $user, string $ability) use (&$allow) {
    return $allow;
});

function callApi(string $method, string $path, int $status, array $data = []): array
{
    global $kernel;
    $request = Request::create('/pages'.$path, $method, [], [], [], [
        'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
    ], json_encode($data));
    $response = $kernel->handle($request);
    if ($response->getStatusCode() !== $status) {
        throw new RuntimeException("$method $path expected $status, got ".$response->getStatusCode().' '.substr($response->getContent(), 0, 400));
    }
    return json_decode($response->getContent(), true) ?? [];
}

function check(bool $ok): void
{
    if (!$ok) {
        throw new RuntimeException('Check failed at line '.debug_backtrace()[0]['line']);
    }
}

callApi('POST', '', 422);
callApi('POST', '', 201, ['title' => 'Alpha', 'internal' => 'private']);
$page = Page::firstOrFail();
check($page->internal === null);
$page->translations()->createMany([
    ['slug' => 'home', 'locale' => 'en'],
    ['slug' => 'accueil', 'locale' => 'fr'],
]);
callApi('POST', '', 201, ['title' => 'Beta']);
$result = callApi('GET', '?filter[translations.slug]=home&include=translations', 200);
check($result['total'] === 1 && count($result['data'][0]['translations']) === 2);
check(callApi('GET', '?filter[translations.slug]=home&filter[translations.locale]=fr', 200)['total'] === 0);
$result = callApi('GET', '?sort=-title&per_page=1', 200);
check($result['data'][0]['title'] === 'Beta' && str_contains($result['next_page_url'], 'sort=-title'));
foreach (['sort=internal', 'filter[internal]=x', 'filter[title][]=x', 'include=private', 'per_page=101'] as $bad) {
    callApi('GET', '?'.$bad, 422);
}
$allow = false;
callApi('GET', '', 403);
callApi('DELETE', '/1', 403);
$allow = true;
callApi('PATCH', '/1', 200, ['title' => 'Updated']);
check(callApi('GET', '/1', 200)['data']['title'] === 'Updated');
callApi('DELETE', '/1', 204);
callApi('GET', '/1', 404);
echo 'Passed on Laravel '.$app->version().PHP_EOL;

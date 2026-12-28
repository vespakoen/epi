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

    public function scopeAlpha($query)
    {
        $query->where('title', 'Alpha');
    }

    public function revisions()
    {
        return $this->hasManyThrough(Revision::class, Translation::class);
    }

    public function draft()
    {
        return $this->hasOne(Revision::class, 'page_title', 'title');
    }

    public function tags()
    {
        return $this->belongsToMany(self::class, 'page_tag', 'owner', 'tag');
    }

    public function labels()
    {
        return $this->morphToMany(Revision::class, 'labelable');
    }

    public function notes()
    {
        return $this->morphMany(Note::class, 'subject');
    }

    public function english()
    {
        return $this->translations()->where('locale', 'en');
    }

    public function translations()
    {
        return $this->hasMany(Translation::class);
    }
}

class Note extends Model {}

class Revision extends Model {}

class Translation extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope('visible', fn ($query) => $query->where('slug', '!=', 'hidden'));
    }

    public function page()
    {
        return $this->belongsTo(Page::class);
    }

    public function scopeLanguage($query, $locale)
    {
        $query->where('locale', $locale);
    }

    public $timestamps = false;
    protected $fillable = ['slug', 'locale'];
}

class PageController extends EpiController
{
    protected string $model = Page::class;
    protected array $filters = ['id', 'title', 'translations.slug', 'translations.locale', 'translations.page.title', 'tags.title', 'tags.translations.slug', 'notes.body', 'english.slug', 'revisions.label', 'draft.label', 'labels.label'];
    protected array $sorts = ['title', 'translations.slug', 'translations.page.title', 'tags.title', 'translations_count'];
    protected array $scopes = ['alpha', 'translations.language'];
    protected array $counts = ['translations'];
    protected array $aggregates = ['sum' => ['translations.id'], 'avg' => ['translations.id'], 'exists' => ['translations']];
    protected array $fields = ['pages' => ['title'], 'translations' => ['slug']];
    protected array $includes = ['translations', 'translations.page'];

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
// Laravel's console exception renderer can otherwise turn a failed check into exit 0.
set_exception_handler(static function (Throwable $failure): never {
    file_put_contents('php://stderr', (string) $failure.PHP_EOL);
    exit(1);
});

$driver = getenv('EPI_TEST_DRIVER') ?: 'sqlite';
if (!in_array($driver, ['sqlite', 'mysql', 'pgsql'], true)) {
    throw new InvalidArgumentException('Unsupported test driver.');
}
config(['database.default' => $driver, 'database.connections.sqlite.database' => ':memory:',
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
Schema::create('revisions', function ($table) {
    $table->id();
    $table->integer('translation_id');
    $table->string('page_title');
    $table->string('label');
});
Revision::insert(['translation_id' => 1, 'page_title' => 'Beta', 'label' => 'draft']);
Schema::create('labelables', function ($table) {
    $table->morphs('labelable');
    $table->integer('revision_id');
});
Illuminate\Support\Facades\DB::table('labelables')->insert([
    ['labelable_id' => 1, 'labelable_type' => Page::class, 'revision_id' => 1],
    ['labelable_id' => 2, 'labelable_type' => Translation::class, 'revision_id' => 1],
]);
Schema::create('page_tag', function ($table) {
    $table->integer('owner');
    $table->integer('tag');
});
Schema::create('notes', function ($table) {
    $table->id();
    $table->morphs('subject');
    $table->string('body');
});
Note::insert([
    ['subject_id' => 1, 'subject_type' => Page::class, 'body' => 'own'],
    ['subject_id' => 1, 'subject_type' => Translation::class, 'body' => 'other'],
]);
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
foreach (['sort=internal', 'filter[internal]=x', 'filter[title][][]=x', 'include=private', 'per_page=101'] as $bad) {
    callApi('GET', '?'.$bad, 422);
}
$page->translations()->create(['slug' => 'hidden', 'locale' => 'en']);
check(callApi('GET', '/1?include=translations.page', 200)['data']['translations'][0]['page']['id'] === 1);
check(count(callApi('GET', '/1?with[]=translations', 200)['data']['translations']) === 2);
check(callApi('GET', '?filter[title][]=Alpha&filter[title][]=Beta', 200)['total'] === 2);
check(callApi('GET', '?filter[id][gte]=1&filter[id][lt]=2', 200)['total'] === 1);
check(callApi('GET', '?filter[id]=>1', 200)['data'][0]['title'] === 'Beta');
check(callApi('GET', '?filter[title]=%25lph%25', 200)['total'] === 1);
check(callApi('GET', '?filter[title][contains]=ph', 200)['total'] === 1);
check(callApi('GET', '?scope[alpha]=true', 200)['total'] === 1);
check(callApi('GET', '?scope[translations.language]=en', 200)['total'] === 1);
check(callApi('GET', '?filter[translations.page.title]=Alpha', 200)['total'] === 1);
check(callApi('GET', '?filter[translations.locale]=en&include=translations&match=translations', 200)['data'][0]['translations'][0]['slug'] === 'home');
check(count(callApi('GET', '?filter[translations.locale]=fr&include=translations&match=translations', 200)['data'][0]['translations']) === 1);
$fields = callApi('GET', '?include=translations&fields[pages]=title&fields[translations]=slug', 200)['data'][0];
check(array_keys($fields) === ['title', 'translations'] && array_keys($fields['translations'][0]) === ['slug']);
$stats = callApi('GET', '?count=translations&sum=translations.id&avg=translations.id&exists=translations&sort=-translations_count', 200)['data'][0];
check($stats['translations_count'] === 2 && $stats['translations_sum_id'] == 3 && $stats['translations_avg_id'] == 1.5 && $stats['translations_exists']);
check(callApi('GET', '?sort=-translations.slug&per_page=1', 200)['total'] === 2);
check(callApi('GET', '?sort=-translations.slug&per_page=1&page=2', 200)['data'][0]['title'] === 'Beta');
check(callApi('GET', '?sort=translations.slug', 200)['data'][0]['title'] === 'Alpha');
check(callApi('GET', '?filter[revisions.label]=draft', 200)['data'][0]['title'] === 'Alpha');
check(callApi('GET', '?filter[draft.label]=draft', 200)['data'][0]['title'] === 'Beta');
$beta = Page::find(2);
$beta->translations()->create(['slug' => 'beta', 'locale' => 'en']);
$page->translations()->create(['slug' => 'zulu', 'locale' => 'de']);
check(callApi('GET', '?sort[translations.slug]=asc', 200)['data'][0]['title'] === 'Alpha');
check(callApi('GET', '?sort=-translations.slug', 200)['data'][0]['title'] === 'Alpha');
check(callApi('GET', '?filter[translations.locale]=en&sort=translations.slug', 200)['data'][0]['title'] === 'Beta');
check(callApi('GET', '?sort=-translations.page.title', 200)['data'][0]['title'] === 'Beta');
check(callApi('GET', '?filter[english.slug]=accueil', 200)['total'] === 0);
check(callApi('GET', '?filter[english.slug]=home&filter[translations.slug]=accueil', 200)['total'] === 1);
$page->tags()->attach([1, 2]);
$beta->tags()->attach([2]);
check(callApi('GET', '?filter[tags.title]=Alpha&sort=tags.title', 200)['total'] === 1);
check(callApi('GET', '?sort=-tags.title', 200)['total'] === 2);
check(callApi('GET', '?filter[tags.translations.slug]=home', 200)['total'] === 1);
check(callApi('GET', '?filter[notes.body]=other', 200)['total'] === 0);
check(callApi('GET', '?filter[notes.body]=own', 200)['total'] === 1);
check(callApi('GET', '?filter[translations.slug]=hidden', 200)['total'] === 0);
$standalone = Vespakoen\Epi\Epi::for(Page::query(), Request::create('/?sort=translations.slug,translations.locale&filter[translations.locale]=en'))
    ->allowedFilters(['translations.locale'])->allowedSorts(['translations.slug', 'translations.locale']);
check(substr_count($standalone->builder()->toSql(), 'join (') === 1);
check($standalone->get()->count() === 2);
check(Vespakoen\Epi\Epi::for($page->translations(), Request::create('/?skip=1&take=1'))->get()->count() === 1);
foreach (['sort[title]=bad', 'scope[delete]=true', 'filter[title][or]=bad', 'count=secret', 'fields[pages]=internal', 'filter[tags.internal]=x', 'match=secret'] as $bad) {
    callApi('GET', '?'.$bad, 422);
}
check(callApi('GET', '?sort=-translations_count', 200)['data'][0]['translations_count'] === 3);
check(callApi('GET', '?skip=1&take=1', 200)['data'][0]['title'] === 'Beta');
check(callApi('GET', '?scopes[]=alpha', 200)['total'] === 1);
callApi('GET', '?take=1000', 422);
callApi('GET', '?skip=1&page=2', 422);
$baseQuery = Page::with(['translations' => fn ($q) => $q->where('locale', 'fr')]);
$restricted = Vespakoen\Epi\Epi::for($baseQuery, Request::create('/?include=translations.page'))
    ->allowedIncludes(['translations.page'])->get()->first();
check($restricted->translations->count() === 1 && $restricted->translations->first()->locale === 'fr');
check(callApi('GET', '?filter[labels.label]=draft', 200)['total'] === 1);
check(callApi('GET', '?filter[title][eq]=%25lph%25', 200)['total'] === 0);
check(callApi('GET', '?filter[title][null]=false', 200)['total'] === 2);
check(callApi('GET', '?filter[id][in]=2,3', 200)['total'] === 1);
check(callApi('GET', '?filter[translations.locale]=fr&include=translations,translations.page&match=translations', 200)['data'][0]['translations'][0]['locale'] === 'fr');
callApi('GET', '/1?include=private', 422);
$projection = Vespakoen\Epi\Epi::for(Page::class, Request::create('/?fields[pages]=title'))
    ->allowedFields(['title'])->builder();
check($projection->pluck('title')->all() === ['Alpha', 'Beta']);
$allow = false;
callApi('GET', '', 403);
callApi('GET', '/1?include=translations', 403);
callApi('PATCH', '/1', 403, ['title' => 'Denied']);
callApi('POST', '', 403, ['title' => 'Denied']);
callApi('DELETE', '/1', 403);
$allow = true;
check(Page::count() === 2 && Page::findOrFail(1)->title === 'Alpha');
callApi('PATCH', '/1', 422, ['title' => '']);
callApi('PATCH', '/1', 200, ['title' => 'Updated']);
check(callApi('GET', '/1', 200)['data']['title'] === 'Updated');
callApi('DELETE', '/1', 204);
callApi('GET', '/1', 404);
echo 'Passed on Laravel '.$app->version().' with '.$driver.PHP_EOL;

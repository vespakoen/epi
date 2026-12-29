# Epi for Laravel 13

This PHP 8.3+ rewrite of [Epi](https://github.com/vespakoen/epi) provides CRUD for one Eloquent model per controller. It keeps dotted equality filters. It infers SQL joins from allowlisted Eloquent paths. It is a new API and requires migration.

## Try the client and demo

The [TypeScript client](client) provides typed CRUD, query encoding and bearer authentication. Run [Fieldbook](demo) to try relationship queries in the browser, sign in with Sanctum, and see how a Laravel policy uses the [scoped Laravel 13 Authority engine](https://github.com/vespakoen/authority-laravel/pull/20) to enforce ownership. Authentication stays in the host app. Keep public routes limited to index and show and apply `auth:sanctum` to protected routes. A public read policy must also accept a guest user.

## Install from GitHub

For the development branch after merge, run these commands from your Laravel 13 application. Pin a commit or tagged version for production.

```sh
composer config repositories.epi vcs https://github.com/vespakoen/epi.git
composer require vespakoen/epi:dev-master
```

## Install locally

Extract the package to packages/epi in a Laravel 13 app. From the app root run

```sh
composer config repositories.epi path packages/epi
composer require vespakoen/epi:@dev
```

No provider is needed. Given a Page model with a translations() relation and title in $fillable, create app/Http/Controllers/PageController.php.

```php
<?php

namespace App\Http\Controllers;

use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Vespakoen\Epi\EpiController;

final class PageController extends EpiController
{
    protected string $model = Page::class;
    protected array $filters = ['id', 'title', 'translations.slug', 'translations.locale'];
    protected array $sorts = ['title', 'created_at', 'translations.slug', 'translations_count'];
    protected array $counts = ['translations'];
    protected array $includes = ['translations'];

    protected function rules(Request $request, ?Model $record): array
    {
        return ['title' => [$record ? 'sometimes' : 'required', 'string', 'max:150']];
    }
}
```

Register in routes/api.php with your application's authentication middleware. This example assumes API routing and Sanctum are installed.

```php
use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

Route::apiResource('pages', PageController::class)->middleware('auth:sanctum');
```

Define a PagePolicy with viewAny, view, create, update and delete. Missing grants deny access. Send Accept: application/json for JSON errors.

## Examples

    GET /api/pages?filter[translations.slug]=home&filter[translations.locale]=en
    GET /api/pages?include=translations&sort=-created_at,title&per_page=10&page=2
    POST /api/pages                     {"title":"Home"}
    GET /api/pages/1
    PATCH /api/pages/1                  {"title":"Welcome"}
    DELETE /api/pages/1

## Automatic joins

    GET /api/pages?filter[translations.locale]=en&sort=translations.slug&include=translations

Epi reads the relationship methods on your models. The example uses one inner join to a grouped translations subquery. Each page must have an English translation. Pages sort by their lowest matching slug. The response includes all visible translations. Add `&match=translations` to return only English translations.

- Dotted filters, sorts and scopes share a join for each common path prefix. A slug and locale on the same path must match the same row. Filtering two different relationships to the same table keeps them separate.
- A sort alone uses a left join so parents with no matching child remain visible. Missing related values sort last. Ascending uses MIN and descending uses MAX for each column independently. The parent primary key breaks ties.
- Grouping by the relationship key before joining prevents multiple children or pivot rows from multiplying parent records or inflating paginator totals. The parent query selects its own columns. Joined fields are never automatically serialized.
- Supported paths include belongsTo, hasOne, hasMany, belongsToMany, hasOneThrough, hasManyThrough, morphOne, morphMany and morphToMany. Epi uses Eloquent's key definitions, pivot joins, morph type constraints, relationship predicates and related model scopes.
- Use ordinary relationships on the same database connection. Dynamic morphTo joins, one-of-many selectors, grouped or limited relationships and custom table aliases are outside the join contract. Use an application query for these. Relationship sorts need columns that support MIN/MAX on your database. Index relationship keys and check query plans for large tables.

## Query reference

Use the same query parameters for index and show. Only explicitly configured names are available.

| Request example | Meaning |
| --- | --- |
| `filter[translations.slug]=home` | Exact match |
| `filter[id][gte]=2&filter[id][lt]=10` | Range. Other comparisons include eq, ne, gt and lte |
| `filter[id][in]=1,2` or `filter[id][]=1&filter[id][]=2` | Up to 100 values |
| `filter[title][contains]=news` | SQL LIKE pattern with surrounding wildcards |
| `filter[title][null]=false` | Non-null value |
| `sort=-created_at,title` or `sort[title]=asc` | Multiple sort columns or legacy syntax |
| `include=translations` or `with[]=translations` | Eager load. Allowlist full paths for nested includes |
| `scope[published]=true` or `scopes[]=published` | Named Eloquent scope without arguments |
| `scope[translations.language]=en` | Named scope on the joined relationship |
| `count=translations&sort=-translations_count` | Count and sort. Sorting by an allowed aggregate alias requests it automatically |
| `fields[pages]=title&fields[translations]=slug` | Narrow serialized attributes without dropping keys needed for hydration |
| `page=2&per_page=10` | Length-aware paginator, default 25 and maximum 100 |
| `skip=10&take=5` | Legacy offset window returning a data array without paginator metadata |

Legacy comparisons recognize leading >=, <=, !=, <>, >, < and =. A leading or trailing percent sign selects LIKE. URL-encode special characters. Use explicit `[eq]` for literal strings with these prefixes. LIKE and contains retain SQL wildcard behavior. Scope arguments are comma-separated strings. Validate arguments inside the scope and expose only safe, read-only scopes.

Optional controller properties can extend the example above. Configure only relationships, scopes and columns that actually exist on the model.

```php
protected array $with = ['author']; // always loaded
protected array $scopes = ['published', 'translations.language'];
protected array $aggregates = [
    'sum' => ['orders.total'],
    'avg' => ['reviews.rating'],
    'exists' => ['subscription'],
];
protected array $fields = ['pages' => ['id', 'title'], 'translations' => ['slug']];
protected int $perPage = 25;
protected int $maxPerPage = 100;
```

Request aggregates using `?sum=orders.total&avg=reviews.rating&exists=subscription`. Aggregates use the direct relationship definition independently of the join filters. Fieldsets only narrow the default output. Keep sensitive attributes hidden on the models.

## Standalone queries

```php
use Vespakoen\Epi\Epi;

return Epi::for($request->user()->pages(), $request)
    ->allowedFilters(['title', 'translations.locale'])
    ->allowedSorts(['translations.slug', 'title'])
    ->allowedIncludes(['translations'])
    ->paginate();
```

Pass a model class, Eloquent builder or relationship. Use builder() for further customization or get() for a collection. Without skip/take, get() is unbounded. Standalone callers handle authorization. The controller applies policies and accepts only validated body fields for writes. Returning an empty rules array disables that write action.

## Migration from Laravel 4

Remove the old provider and aliases. Replace the old controller and validation properties with the example above. Update clients for the JSON data envelope and default pagination. The former adapter system, HTML helpers, Artisan generator, event hooks and configurable parameter names are not included. Use query(), epi() and serialize() for controller customization.

## Visibility and ownership

The index checks viewAny once. Override query(Request $request): Builder to restrict rows for lists and individual lookups, for example by tenant. Set ownership on create in a model observer or override store. A query restriction alone cannot assign ownership. Use model visibility settings or override serialize(Model $record): array to restrict output. Only expose relationships safe to read or search. Included rows do not receive individual policy checks.

## Test

Run `composer install` and `composer test` with PDO SQLite enabled. The default suite boots Laravel with an in-memory database and test authorization callbacks.

To test a server database, use a fresh, empty test database for each run. The suite creates tables and writes fixtures. Set `DB_HOST`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` for that database, then run `EPI_TEST_DRIVER=mysql composer test` or `EPI_TEST_DRIVER=pgsql composer test`. Install the corresponding PDO driver. Decimal aggregates may serialize as strings depending on the driver.

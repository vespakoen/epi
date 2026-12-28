# Epi for Laravel 13

This PHP 8.3+ rewrite of [Epi](https://github.com/vespakoen/epi) provides CRUD for one Eloquent model per controller. It keeps dotted equality filters. It replaces the Laravel 4 provider, manipulators and client-selected joins with controller configuration and Eloquent relationship queries. It is a new API and requires migration.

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
    protected array $filters = ['title', 'translations.slug', 'translations.locale'];
    protected array $sorts = ['title', 'created_at'];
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

- Filters use AND. Conditions on the same path must match one related row. Includes load all visible related rows, independent of filters.
- Sorting uses local columns only. Prefix with - for descending. The primary key breaks ties. Pages default to 25 rows and allow 1–100. Invalid fields within filter, include or sort return 422. Unrelated query parameters are ignored.
- Lists use Laravel's paginator JSON. Single records use a data envelope. Creation returns 201 and deletion returns 204. Single-record URLs use getRouteKeyName().
- Writes use validated body fields and Eloquent mass assignment. Limit nested array keys in your rules. Return an empty rules array to disable a write action.

## Visibility and ownership

The index checks viewAny once. Override query(Request $request): Builder to restrict rows for lists and individual lookups, for example by tenant. Set ownership on create in a model observer or override store. A query restriction alone cannot assign ownership. Use model visibility settings or override serialize(Model $record): array to restrict output. Only expose relationships safe to read or search. Included rows do not receive individual policy checks.

## Test

From the package directory run composer install and composer test with PDO SQLite enabled. The integration suite boots Laravel with an in-memory database and test authorization callbacks. It does not use your app database.

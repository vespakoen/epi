# Fieldbook

Try the Epi TypeScript client against a local Laravel 13 API. Use PHP 8.3+, Composer, PDO SQLite, Node 20+ and npm. From the repository root run

```sh
npm ci --prefix client
npm test --prefix client
cd demo
composer install
php setup.php
php -S 127.0.0.1:8123 -t public public/index.php
```

Visit http://127.0.0.1:8123/ and try filtering by author and sorting by author name. The live query shows how the client asks Epi to join the author table. Sign in with the sample password `field-notes`. Keep the server on localhost. These shared test credentials and the PHP development server are for local use only.

| Account | Read | Create | Edit and delete |
| --- | --- | --- | --- |
| Guest | All | No | No |
| Ada, contributor@example.test | All | Yes | Own notes |
| Leo, editor@example.test | All | Yes | All notes |

Run `node demo/integration.mjs` from the repository root in another terminal. It exercises the running API using temporary notes. The login endpoint permits ten attempts per minute. Setup refuses to overwrite an existing demo database.

## Authentication and authorization

1. [Routes](routes/api.php) expose index and show publicly. Login verifies a password hash. Sanctum authenticates bearer tokens on create, update, delete and logout. Tokens expire after an hour. Logout revokes the active token. Reloading the browser drops the in-memory token without revoking it.
2. Epi calls Laravel Gate. The [policy](app/NotePolicy.php) uses nullable users for public reads and delegates write decisions to Authority. Unknown roles get no grant. Unauthorized writes return 401 without a valid token and 403 with insufficient privileges.
3. [Note](app/Note.php) assigns ownership from the authenticated user. Clients cannot assign author_id. All notes here are public. For private records, also restrict the Epi controller's query by user or tenant. List authorization alone does not filter rows.

## Using the original Authority engine

The [Laravel 3 bundle](https://github.com/vespakoen/authority-laravel/tree/ea8a9d48174cae4437220f0ea744de576ce55f02) predates Composer. The demo's composer.json pins that commit and classmaps only ability.php and rule.php. Laravel 13 replaces the old bundle initialization, auth facade and migrations. The policy sets up action aliases and allow rules for the current user, calls Ability::can with the model class and optional instance, and resets static state in finally.

This example targets sequential PHP requests. Do not share that static rule engine across concurrent requests. For production workers, port the rules to request-local objects or native policies. Neither Authority nor Sanctum is required by Epi itself.

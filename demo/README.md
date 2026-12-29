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

## Authority and the client

The demo pins [Authority PR #20](https://github.com/vespakoen/authority-laravel/pull/20) via Composer. The dependency is a development branch until a compatible release is tagged. Switch the demo to a merged reference or tag before removing that branch. For an existing checkout run `composer update vespakoen/authority-laravel` inside demo and rebuild the client. No database changes are needed.

[Application bootstrap](bootstrap/app.php) configures the scoped rule engine once per request. Each decision receives an explicit user. The [note policy](app/NotePolicy.php) checks class-level create access and instance-level update and delete access. A matching deny wins. No static reset or global current user is needed.

The login response includes `abilities.create`. Every note contains `abilities.update` and `abilities.delete`, including on public reads. Sanctum recognizes an optional token on reads and requires a valid token on writes. Responses are private and non-cacheable. The [browser](public/app.js) uses the client's `can()` helper to show buttons, while Gate authorizes each write independently. Never trust a client-supplied ability or user ID.

The demo illustrates bearer tokens for API consumers. For a first-party web SPA, use Sanctum's stateful cookie and CSRF flow. Neither Sanctum nor Authority is required by Epi itself.

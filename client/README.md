# Epi TypeScript client

A dependency-free ESM client for browsers and Node 20+ with fetch. Run `npm ci && npm test` in this directory to build JavaScript and declarations. Install the built directory from your application with `npm install /path/to/epi/client`. This package is not published to npm.

```ts
import { Epi, can, type Abilities } from '@vespakoen/epi';

interface Note {
  id: number;
  title: string;
  body: string;
  abilities?: Abilities<'update' | 'delete'>;
  author?: { name: string };
}

let token: string | undefined;
const api = new Epi('/api', { token: () => token });
const notes = api.resource<Note, Pick<Note, 'title' | 'body'>>('notes');
const auth = await api.login<{id: number; name: string}, 'create'>({
  email: 'contributor@example.test', password: 'field-notes',
});
token = auth.token;
console.log(can(auth, 'create'));
const page = await notes.list({
  filter: { 'author.name': 'Ada', id: { gte: 1 } },
  include: ['author'], sort: ['author.name', '-id'], per_page: 4,
});
console.log(page.total, page.data);
const { data } = await notes.show(1, { include: ['author'] });
console.log(can(data, 'update'));
try {
  await api.logout();
} finally {
  token = undefined;
}
```

The optional login and logout helpers POST to `login` and `logout` relative to the API base. Supply another path as the second login argument or first logout argument. Login expects user and token, with optional abilities. Logout expects HTTP 204. The caller manages credentials and token lifetime. The `can(subject, action)` helper only accepts an explicit true in the abilities map. Use it for UI hints. Laravel must authorize every write.

Use an absolute base URL in Node. Assign the bearer token returned by your application's login endpoint to `token`. The client reads it on each call and never persists it. The optional fetch override supports custom authentication. See the [demo](../demo) for login and revocation.

- `create(input)` and `update(id, patch)` resolve to a data envelope. `remove(id)` resolves to void.
- `list(query, signal)` returns a Laravel paginator. `window(skip, take, query)` returns the legacy data envelope. Pass an AbortSignal to list or show to cancel a read.
- Scalars use literal equality. Specify operators explicitly for comparisons, contains, like, null and in. Other options include scope, fields, match, count, sum, avg and exists. Configure the corresponding server allowlists.
- HTTP errors throw EpiError with status and a Laravel errors map. Fetch failures and cancellation propagate unchanged.
- The generic model type describes the expected response. Mark optional includes or sparse fields accordingly. The client does not validate JSON at runtime.

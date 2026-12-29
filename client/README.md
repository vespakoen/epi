# Epi TypeScript client

A dependency-free ESM client for browsers and Node 20+ with fetch. Run `npm ci && npm test` in this directory to build JavaScript and declarations. Install the built directory from your application with `npm install /path/to/epi/client`. This package is not published to npm.

```ts
import { Epi, EpiError } from '@vespakoen/epi';

interface Note {
  id: number;
  title: string;
  body: string;
  author?: { name: string };
}

let token: string | undefined;
const api = new Epi('/api', { token: () => token });
const notes = api.resource<Note, Pick<Note, 'title' | 'body'>>('notes');
const page = await notes.list({
  filter: { 'author.name': 'Ada', id: { gte: 1 } },
  include: ['author'], sort: ['author.name', '-id'], per_page: 4,
});
console.log(page.total, page.data);
const { data } = await notes.show(1, { include: ['author'] });
```

Use an absolute base URL in Node. Assign the bearer token returned by your application's login endpoint to `token`. The client reads it on each call and never persists it. The optional fetch override supports custom authentication. See the [demo](../demo) for login and revocation.

- `create(input)` and `update(id, patch)` resolve to a data envelope. `remove(id)` resolves to void.
- `list(query, signal)` returns a Laravel paginator. `window(skip, take, query)` returns the legacy data envelope. Pass an AbortSignal to list or show to cancel a read.
- Scalars use literal equality. Specify operators explicitly for comparisons, contains, like, null and in. Other options include scope, fields, match, count, sum, avg and exists. Configure the corresponding server allowlists.
- HTTP errors throw EpiError with status and a Laravel errors map. Fetch failures and cancellation propagate unchanged.
- The generic model type describes the expected response. Mark optional includes or sparse fields accordingly. The client does not validate JSON at runtime.

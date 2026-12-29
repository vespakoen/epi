import test from 'node:test';
import assert from 'node:assert/strict';
import { Epi, EpiError, encodeQuery } from '../dist/index.js';

test('preserves literal filters and encodes nested Epi options', () => {
  const params = new URLSearchParams(encodeQuery({
    filter: { title: '>50% & tea', id: { in: [3, 5] }, 'author.name': { contains: 'Ada' } },
    include: ['author', 'tags'], fields: { notes: ['id', 'title'] }, sort: ['-id'],
    scope: { published: true }, count: ['tags'], per_page: 2,
  }));
  assert.equal(params.get('filter[title][eq]'), '>50% & tea');
  assert.deepEqual(params.getAll('filter[id][in][]'), ['3', '5']);
  assert.equal(params.get('filter[author.name][contains]'), 'Ada');
  assert.equal(params.get('fields[notes]'), 'id,title');
  assert.equal(params.get('include'), 'author,tags');
  assert.equal(params.get('scope[published]'), 'true');
  assert.equal(params.get('count'), 'tags');
  assert.throws(() => encodeQuery({ filter: { id: { in: [] } } }), RangeError);
});

test('handles errors from non-JSON upstreams', async () => {
  const api = new Epi('/api', {fetch: async () => new Response('offline', {status: 503})});
  await assert.rejects(api.resource('notes').list(), e => e instanceof EpiError && e.status === 503);
});

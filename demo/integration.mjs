import assert from 'node:assert/strict';
import { Epi, EpiError } from '../client/dist/index.js';

const base = 'http://127.0.0.1:8123/api';
let token;
const notes = new Epi(base, {token: () => token}).resource('notes');
const status = code => e => e instanceof EpiError && e.status === code;
async function login(role) {
  const res = await fetch(base + '/login', {
    method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json'},
    body: JSON.stringify({email: role + '@example.test', password: 'field-notes'}),
  });
  assert.equal(res.status, 200);
  const auth = await res.json();
  token = auth.token;
  return auth.user;
}
async function logout() {
  const res = await fetch(base + '/logout', {method: 'POST', headers: {Authorization: 'Bearer ' + token}});
  assert.equal(res.status, 204);
}

const list = await notes.list({include: ['author'], filter: {'author.name': 'Ada'}, sort: ['author.name'], per_page: 1});
assert.equal(list.data[0].author.name, 'Ada');
assert.equal(list.data[0].author.password, undefined);
assert.equal((await notes.window(0, 1)).data.length, 1);
await assert.rejects(notes.create({title: 'guest'}), status(401));
await assert.rejects(notes.remove(1), status(401));
const editor = await login('editor');
const other = (await notes.create({title: 'Test', body: 'Editor note'})).data;
await logout();
const contributor = await login('contributor');
await assert.rejects(notes.update(other.id, {title: 'No'}), status(403));
await assert.rejects(notes.remove(other.id), status(403));
await assert.rejects(notes.create({}), e => status(422)(e) && !!e.errors.title);
const own = (await notes.create({title: '>50%', body: 'Test', author_id: editor.id})).data;
assert.equal(own.author_id, contributor.id);
assert.equal((await notes.list({filter: {title: '>50%', id: {in: [own.id]}}})).total, 1);
assert.equal((await notes.update(own.id, {title: 'Edited'})).data.title, 'Edited');
assert.equal((await notes.show(own.id, {include: ['author']})).data.author.name, contributor.name);
const delegated = (await notes.create({title: 'For review', body: 'Contributor note'})).data;
await notes.remove(own.id);
await logout();
await assert.rejects(notes.create({title: 'revoked'}), status(401));
await login('editor');
assert.equal((await notes.update(delegated.id, {title: 'Reviewed'})).data.title, 'Reviewed');
await notes.remove(delegated.id);
await notes.remove(other.id);
await logout();
console.log('Public reads, Authority ownership, Sanctum login/logout and client CRUD passed');

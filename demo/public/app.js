import { Epi, encodeQuery } from '/client.js';

const $ = selector => document.querySelector(selector);
let token, user, selected, pending, page = 1;
const notes = new Epi('/api', {token: () => token}).resource('notes');

function element(tag, text) {
  const node = document.createElement(tag);
  node.textContent = text;
  return node;
}

function card(note) {
  const article = element('article', '');
  const row = element('div', '');
  const badge = element('b', note.author.name[0]);
  if (note.author.name === 'Leo') badge.className = 'leo';
  row.append(badge, note.author.name, element('time', new Date(note.created_at).toLocaleDateString('en-GB', {
    day: 'numeric', month: 'short',
  })));
  if (user && (user.id === note.author_id || user.role === 'editor')) {
    const edit = element('button', 'Edit');
    edit.onclick = () => openEditor(note);
    const remove = element('button', 'Delete');
    remove.onclick = async () => {
      if (!confirm('Delete “' + note.title + '”?')) return;
      try {
        await notes.remove(note.id);
        await refresh();
      } catch (error) {
        report(error);
      }
    };
    row.append(edit, remove);
  }
  article.append(row, element('h2', note.title), element('p', note.body));
  return article;
}

function session(auth) {
  token = auth?.token;
  user = auth?.user;
  $('#auth').textContent = user ? 'Sign out' : 'Sign in';
  $('#identity').textContent = user ? user.name + ' · ' + user.role : '';
  $('#add').hidden = !user;
  $('#notes').replaceChildren();
}

function report(error) {
  if (error.status === 401) {
    session();
    $('#edit').close();
    refresh().then(() => { $('#status').textContent = 'Session expired. Sign in again.'; });
  } else {
    $('#status').textContent = error.message;
  }
}

async function refresh() {
  pending?.abort();
  pending = new AbortController();
  const filter = {};
  if ($('#search').value.trim()) filter.title = {contains: $('#search').value.trim()};
  if ($('#author').value) filter['author.name'] = $('#author').value;
  const query = {include: ['author'], filter, sort: [$('#sort').value], per_page: 4, page};
  $('#query').textContent = 'GET /api/notes?' + decodeURIComponent(encodeQuery(query));
  try {
    const result = await notes.list(query, pending.signal);
    if (page > result.last_page) {
      page = result.last_page;
      return refresh();
    }
    $('#status').textContent = result.total ? '' : 'No notes match these filters.';
    $('#notes').replaceChildren(...result.data.map(card));
    $('nav').hidden = result.last_page <= 1;
    $('#page').textContent = page + ' / ' + result.last_page;
    $('#prev').disabled = page === 1;
    $('#next').disabled = page === result.last_page;
  } catch (error) {
    if (error.name !== 'AbortError') report(error);
  }
}

for (const el of document.querySelectorAll('.toolbar input,.toolbar select')) {
  el.oninput = () => { page = 1; refresh(); };
}
$('#prev').onclick = () => { page--; refresh(); };
$('#next').onclick = () => { page++; refresh(); };
$('#add').onclick = () => openEditor();
function openEditor(note) {
  selected = note?.id;
  $('#edit h2').textContent = note ? 'Edit note' : 'New note';
  $('#edit input').value = note?.title ?? '';
  $('#edit textarea').value = note?.body ?? '';
  $('#edit output').textContent = '';
  $('#edit').showModal();
}

async function auth(path, data) {
  const headers = {Accept: 'application/json', 'Content-Type': 'application/json'};
  if (token) headers.Authorization = 'Bearer ' + token;
  const response = await fetch('/api/' + path, {method: 'POST', headers, body: JSON.stringify(data)});
  if (response.status === 204 || (response.status === 401 && path === 'logout')) return;
  const result = await response.json();
  if (!response.ok) throw new Error(result.message);
  return result;
}

$('#auth').onclick = async () => {
  if (!user) return $('#login').showModal();
  try {
    await auth('logout');
    session();
    await refresh();
  } catch (error) { report(error); }
};

for (const dialog of document.querySelectorAll('dialog')) {
  const form = dialog.querySelector('form');
  form.querySelector('.cancel').onclick = () => dialog.close();
  form.onsubmit = async event => {
    event.preventDefault();
    const button = form.querySelector('button:last-child');
    button.disabled = true;
    try {
      const data = Object.fromEntries(new FormData(form));
      if (dialog.id === 'login') {
        session(await auth('login', data));
        form.reset();
      } else if (selected) {
        await notes.update(selected, data);
      } else {
        await notes.create(data);
        $('#search').value = $('#author').value = '';
        $('#sort').value = '-id';
        page = 1;
      }
      dialog.close();
      page = 1;
      await refresh();
    } catch (error) {
      if (error.status === 401) report(error);
      else form.querySelector('output').textContent = error.message;
    } finally { button.disabled = false; }
  };
}
refresh();

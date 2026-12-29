import { Epi, can, type Abilities } from '../dist/index.js';

interface Note {
  title: string;
  abilities?: Abilities<'update' | 'delete'>;
}

async function example(client: Epi) {
  const auth = await client.login<{id: number}, 'create'>({email: 'guest@example.test'});
  can(auth, 'create');
  const notes = client.resource<Note, {title: string}>('notes');
  const {data} = await notes.show(1);
  can(data, 'update');
  // @ts-expect-error The API only supplies update and delete on this record.
  can(data, 'manage');
  // @ts-expect-error Ownership is assigned on the server.
  await notes.create({title: 'Hello', author_id: 7});
}

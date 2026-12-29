<?php

namespace App;

use Authority\Ability;

class NotePolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, Note $note): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function update(User $user, Note $note): bool
    {
        return $this->allows($user, 'update', $note);
    }

    public function delete(User $user, Note $note): bool
    {
        return $this->allows($user, 'delete', $note);
    }

    private function allows(User $user, string $action, ?Note $note = null): bool
    {
        // The original engine holds static rules. Never share them between decisions.
        Ability::reset();
        try {
            Ability::action_alias('manage', ['create', 'update', 'delete']);
            Ability::action_alias('modify', ['update', 'delete']);
            if ($user->role === 'editor') {
                Ability::allow('manage', Note::class);
            } elseif ($user->role === 'contributor') {
                Ability::allow('create', Note::class);
                Ability::allow('modify', Note::class, fn (Note $row) => $row->author_id === $user->id);
            }

            return Ability::can($action, Note::class, $note);
        } finally {
            Ability::reset();
        }
    }
}

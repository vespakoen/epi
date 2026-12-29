<?php

namespace App;

use Vespakoen\Authority\Authority;

final class NotePolicy
{
    public function __construct(private readonly Authority $authority) {}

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
        return $this->authority->can($user, 'create', Note::class);
    }

    public function update(User $user, Note $note): bool
    {
        return $this->authority->can($user, 'update', $note);
    }

    public function delete(User $user, Note $note): bool
    {
        return $this->authority->can($user, 'delete', $note);
    }
}

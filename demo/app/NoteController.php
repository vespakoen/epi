<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Vespakoen\Epi\EpiController;

class NoteController extends EpiController
{
    protected string $model = Note::class;
    protected array $filters = ['title', 'author.name', 'id'];
    protected array $sorts = ['title', 'id', 'author.name'];
    protected array $includes = ['author'];
    protected array $fields = ['notes' => ['id', 'title', 'body'], 'author' => ['name']];

    protected function rules(Request $request, ?Model $record): array
    {
        $presence = $record ? 'sometimes' : 'required';

        return [
            'title' => [$presence, 'required', 'string', 'max:90'],
            'body' => [$presence, 'required', 'string', 'max:1200'],
        ];
    }
}

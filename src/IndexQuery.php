<?php

declare(strict_types=1);

namespace Vespakoen\Epi;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class IndexQuery
{
    public function __construct(
        private array $filters,
        private array $sorts,
        private array $includes,
    ) {}

    public function paginate(Builder $query, Request $request): LengthAwarePaginator
    {
        $input = Validator::make($request->query(), [
            'filter' => 'sometimes|array',
            'filter.*' => 'required|string|max:500',
            'sort' => 'sometimes|string|max:500',
            'include' => 'sometimes|string|max:500',
            'page' => 'sometimes|integer|min:1|max:1000000',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ])->validated();

        $relations = [];
        foreach ($input['filter'] ?? [] as $field => $value) {
            $this->check('filter', $field, $this->filters);
            $dot = strrpos($field, '.');
            if ($dot === false) {
                $query->where($query->qualifyColumn($field), '=', $value);
            } else {
                $relations[substr($field, 0, $dot)][substr($field, $dot + 1)] = $value;
            }
        }

        // All predicates for one path must match the same related row.
        foreach ($relations as $path => $conditions) {
            $query->whereHas($path, static function (Builder $related) use ($conditions) {
                foreach ($conditions as $column => $value) {
                    $related->where($related->qualifyColumn($column), '=', $value);
                }
            });
        }

        foreach ($this->items($input, 'include') as $path) {
            $this->check('include', $path, $this->includes);
            $query->with($path);
        }

        $key = $query->getModel()->getKeyName();
        $sorted = [];
        foreach ($this->items($input, 'sort') as $sort) {
            $descending = str_starts_with($sort, '-');
            $column = $descending ? substr($sort, 1) : $sort;
            $this->check('sort', $column, array_diff($this->sorts, $sorted));
            $query->orderBy($query->qualifyColumn($column), $descending ? 'desc' : 'asc');
            $sorted[] = $column;
        }
        if (!in_array($key, $sorted, true)) {
            $query->orderBy($query->qualifyColumn($key));
        }

        return $query->paginate((int) ($input['per_page'] ?? 25), page: (int) ($input['page'] ?? 1))
            ->appends($input);
    }

    private function items(array $input, string $key): array
    {
        return isset($input[$key]) ? explode(',', $input[$key]) : [];
    }

    private function check(string $key, mixed $field, array $allowed): void
    {
        if (!is_string($field) || !in_array($field, $allowed, true)) {
            throw ValidationException::withMessages([$key => "Invalid $key field."]);
        }
    }
}

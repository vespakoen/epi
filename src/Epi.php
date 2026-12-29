<?php

declare(strict_types=1);

namespace Vespakoen\Epi;

use Illuminate\Database\Eloquent\{Builder, Collection, Model};
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Epi
{
    private array $filters = [];
    private array $includes = [];
    private array $sorts = [];
    private array $scopes = [];
    private array $aggregates = [];
    private array $fields = [];
    private array $defaults = [];
    private array $input;
    private JoinNode $root;

    private function __construct(private Builder $source, Request $request)
    {
        $this->input = $request->query();
    }

    public static function for(string|Builder|Relation $source, ?Request $request = null): self
    {
        if (is_string($source)) {
            $source = $source::query();
        }
        if ($source instanceof Relation) {
            $source = $source->getQuery();
        }

        return new self($source, $request ?? request());
    }

    public function allowedFilters(array $fields): self
    {
        $this->filters = $fields;
        return $this;
    }

    public function allowedIncludes(array $paths, array $defaults = []): self
    {
        $this->includes = $paths;
        $this->defaults = $defaults;
        return $this;
    }

    public function allowedSorts(array $fields): self
    {
        $this->sorts = $fields;
        return $this;
    }

    public function allowedScopes(array $names): self
    {
        $this->scopes = $names;
        return $this;
    }

    public function allowedAggregates(array $definitions): self
    {
        $this->aggregates = $definitions;
        return $this;
    }

    public function allowedFields(array $fields): self
    {
        $this->fields = $fields;
        return $this;
    }

    public function get(int $max = 100): Collection
    {
        $query = $this->builder();
        if (array_key_exists('skip', $this->input) || array_key_exists('take', $this->input)) {
            if (isset($this->input['page']) || isset($this->input['per_page'])) {
                self::invalid('page');
            }
            $window = Validator::make($this->input, [
                'skip' => 'sometimes|integer|min:0|max:1000000',
                'take' => "sometimes|integer|min:1|max:$max",
            ])->validated();
            $query->skip((int) ($window['skip'] ?? 0))->take((int) ($window['take'] ?? min(25, $max)));
        }

        return $query->get();
    }

    public function paginate(int $default = 25, int $max = 100): LengthAwarePaginator
    {
        $window = Validator::make($this->input, [
            'page' => 'sometimes|integer|min:1|max:1000000',
            'per_page' => "sometimes|integer|min:1|max:$max",
        ])->validated();
        if (isset($this->input['skip']) || isset($this->input['take'])) {
            self::invalid('page');
        }

        return $this->builder()->paginate((int) ($window['per_page'] ?? min($default, $max)),
            page: (int) ($window['page'] ?? 1))->appends($this->input);
    }

    public function builder(): Builder
    {
        $query = clone $this->source;
        if ($query->getQuery()->columns === null) {
            $query->select($query->qualifyColumn('*'));
        }
        $this->root = new JoinNode();
        foreach ($this->map('filter') as $field => $value) {
            self::check('filter', $field, $this->filters);
            [$node, $column] = $this->target($field);
            Filters::add($node, $column, $value);
        }
        $this->applyScopes();
        [$directions, $aliases] = $this->orders($query);
        $columns = $this->root->apply($query, $directions);
        foreach ($directions as $i => $direction) {
            $column = $columns[$i] ?? $aliases[$i];
            if (str_starts_with($column, 'epi_rel_')) {
                $wrapped = $query->getQuery()->getGrammar()->wrap($column);
                $query->orderByRaw("case when $wrapped is null then 1 else 0 end");
            }
            $query->orderBy($column, $direction);
        }
        $key = $query->getModel()->getQualifiedKeyName();
        if (!in_array($key, $columns, true)) {
            $query->orderBy($key);
        }
        $this->loadRelations($query);
        $this->selectFields($query);

        return $query;
    }

    private function target(string $field): array
    {
        $parts = explode('.', $field);
        $column = array_pop($parts);
        return [$this->root->path(implode('.', $parts)), $column];
    }

    private function applyScopes(): void
    {
        $scopes = $this->map('scope');
        foreach ($this->map('scopes') as $path => $names) {
            $prefix = is_int($path) ? '' : "$path.";
            foreach ((array) $names as $name) {
                if (!is_string($name)) {
                    self::invalid('scopes');
                }
                $scopes[$prefix.$name] = 'true';
            }
        }
        foreach ($scopes as $name => $value) {
            if (is_int($name)) {
                $name = $value;
                $value = 'true';
            }
            self::check('scope', $name, $this->scopes);
            if (!is_string($value) || strlen($value) > 500) {
                self::invalid('scope');
            }
            [$node, $scope] = $this->target($name);
            $args = $value === 'true' ? [] : explode(',', $value);
            $node->constrain(static function (Builder $builder) use ($scope, $args) {
                if (!$builder->hasNamedScope($scope)) {
                    self::invalid('scope');
                }
                try {
                    $builder->scopes([$scope => $args]);
                } catch (\TypeError) {
                    self::invalid('scope');
                }
            });
        }
    }

    private function applyAggregates(Builder $query, array $sorted): array
    {
        $aliases = [];
        foreach (['count', 'exists', 'sum', 'avg'] as $function) {
            $requested = $this->items($function);
            $allowed = $this->aggregates[$function] ?? [];
            foreach ($requested as $field) {
                self::check($function, $field, $allowed);
            }
            foreach ($allowed as $field) {
                [$relation, $column] = array_pad(explode('.', $field, 2), 2, '*');
                $alias = Str::snake($relation).'_'.$function.($column === '*' ? '' : '_'.$column);
                if (in_array($field, $requested, true) || in_array($alias, $sorted, true)) {
                    $query->withAggregate("$relation as $alias", $column, $function);
                    $aliases[] = $alias;
                }
            }
        }

        return $aliases;
    }

    private function orders(Builder $query): array
    {
        $sort = $this->input['sort'] ?? [];
        $items = is_string($sort) ? $this->items('sort') : $this->map('sort');
        $directions = $seen = $selected = [];
        foreach ($items as $name => $item) {
            if (!is_string($item)) {
                self::invalid('sort');
            }
            if (is_int($name)) {
                $desc = str_starts_with($item, '-');
                $name = $desc ? substr($item, 1) : $item;
                $item = $desc ? 'desc' : 'asc';
            }
            self::check('sort', $name, array_diff($this->sorts, $seen));
            self::check('sort', $item, ['asc', 'desc']);
            $seen[] = $name;
            $directions[] = $item;
        }
        $aliases = $this->applyAggregates($query, $seen);
        foreach ($seen as $i => $name) {
            if (in_array($name, $aliases, true)) {
                $selected[$i] = $name;
            } else {
                [$node, $column] = $this->target($name);
                $node->sort($i, $column);
            }
        }
        return [$directions, $selected];
    }

    private function loadRelations(Builder $query): void
    {
        $requested = array_merge($this->items('include'), $this->items('with'));
        foreach ($requested as $path) {
            self::check('include', $path, $this->includes);
        }
        $paths = array_unique(array_merge($this->defaults, $requested));
        $matched = $this->items('match');
        foreach ($matched as $path) {
            self::check('match', $path, $paths);
        }
        // Preserve constraints registered on the base builder, including parent paths.
        $existing = $query->getEagerLoads();
        $query->with($paths);
        $loads = $existing + $query->getEagerLoads();
        foreach ($matched as $path) {
            $node = $this->root->path($path);
            $previous = $loads[$path];
            $loads[$path] = static function (Relation $relation) use ($node, $previous) {
                $previous($relation);
                $builder = $relation->getQuery();
                if ($builder->getQuery()->columns === null && !$relation instanceof BelongsToMany) {
                    $builder->select($builder->qualifyColumn('*'));
                }
                $node->apply($builder);
            };
        }
        $query->setEagerLoads($loads);
    }

    private function selectFields(Builder $query): void
    {
        $sets = [];
        $table = $query->getModel()->getTable();
        $allowed = array_is_list($this->fields) ? [$table => $this->fields] : $this->fields;
        foreach ($this->map('fields') as $path => $csv) {
            if (!isset($allowed[$path]) || !is_string($csv)) {
                self::invalid('fields');
            }
            $sets[$path] = explode(',', $csv);
            foreach ($sets[$path] as $field) {
                self::check('fields', $field, $allowed[$path]);
            }
        }
        if ($sets) {
            $query->afterQuery(static function ($models) use ($sets, $table) {
                foreach ($models as $model) {
                    // pluck() also fires afterQuery, with scalar values.
                    if ($model instanceof Model) {
                        self::restrict($model, $sets, $table);
                    }
                }
                return $models;
            });
        }
    }

    private static function restrict(Model $model, array $sets, string $table, string $path = ''): void
    {
        $fields = $sets[$path ?: $table] ?? null;
        if ($fields !== null) {
            $model->makeHidden(array_diff(array_keys($model->attributesToArray()), $fields));
        }
        foreach ($model->getRelations() as $name => $related) {
            $next = ltrim("$path.$name", '.');
            if (!isset($sets[$next]) && !array_filter(array_keys($sets), fn ($key) => str_starts_with($key, $next.'.'))) {
                continue;
            }
            foreach ($related instanceof Collection ? $related : [$related] as $child) {
                if ($child instanceof Model) {
                    self::restrict($child, $sets, $table, $next);
                }
            }
        }
    }

    private function map(string $key): array
    {
        $items = $this->input[$key] ?? [];
        if (!is_array($items) || count($items) > 100) {
            self::invalid($key);
        }
        return $items;
    }

    private function items(string $key): array
    {
        $value = $this->input[$key] ?? [];
        $items = is_string($value) ? explode(',', $value) : $this->map($key);
        if (!array_is_list($items) || count($items) > 100 || count(array_filter($items, 'is_string')) !== count($items)) {
            self::invalid($key);
        }
        return array_unique($items);
    }

    private static function check(string $key, mixed $field, array $allowed): void
    {
        if (!is_string($field) || !in_array($field, $allowed, true)) {
            self::invalid($key);
        }
    }

    private static function invalid(string $key): never
    {
        throw ValidationException::withMessages([$key => "Invalid $key parameter."]);
    }
}

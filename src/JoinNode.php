<?php

declare(strict_types=1);

namespace Vespakoen\Epi;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, BelongsToMany, HasOneOrMany, HasOneOrManyThrough, MorphOneOrMany, MorphTo, MorphToMany, Relation};
use Illuminate\Validation\ValidationException;

/** One node per shared relationship prefix, including the root model. */
final class JoinNode
{
    private array $children = [];
    private array $constraints = [];
    private array $columns = [];

    public function path(string $path): self
    {
        $node = $this;
        foreach ($path === '' ? [] : explode('.', $path) as $name) {
            $node = $node->children[$name] ??= new self();
        }

        return $node;
    }

    public function constrain(callable $constraint): void
    {
        $this->constraints[] = $constraint;
    }

    public function sort(int $index, string $column): void
    {
        $this->columns[$index] = $column;
    }

    public function required(): bool
    {
        foreach ($this->children as $child) {
            if ($child->required()) {
                return true;
            }
        }

        return (bool) $this->constraints;
    }

    /** Return qualified sort columns keyed by the original sort position. */
    public function apply(Builder $query, array $directions = []): array
    {
        foreach ($this->constraints as $constraint) {
            $constraint($query);
        }
        $columns = [];
        foreach ($this->columns as $i => $column) {
            if (isset($directions[$i])) {
                $columns[$i] = $query->qualifyColumn($column);
            }
        }

        $number = 0;
        foreach ($this->children as $name => $child) {
            $required = $child->required();
            if (!$required && !$directions) {
                continue;
            }

            // Keep the relationship's own predicates, pivot joins and global scopes.
            $relation = Relation::noConstraints(fn () => $query->getModel()->$name());
            [$parent, $key] = self::keys($relation);
            $related = clone $relation->getQuery();
            $sorts = $child->apply($related, $directions);
            $sub = $related->toBase();
            if ($sub->limit !== null || $sub->offset || $sub->groups || $sub->unions || $sub->havings) {
                throw ValidationException::withMessages(['relation' => 'Unsupported grouped or limited relationship.']);
            }

            // Collapse each branch before joining it, even for nested many-to-many paths.
            $alias = 'epi_rel_'.(++$number);
            $sub->reorder()->select("$key as epi_key")->groupBy($key);
            foreach ($sorts as $i => $column) {
                $fn = $directions[$i] === 'asc' ? 'min' : 'max';
                $wrapped = $sub->getGrammar()->wrap($column);
                $sub->selectRaw("$fn($wrapped) as epi_sort_$i");
                $columns[$i] = "$alias.epi_sort_$i";
            }
            $query->joinSub($sub, $alias, $parent, '=', "$alias.epi_key", $required ? 'inner' : 'left');
        }

        return $columns;
    }

    private static function keys(Relation $relation): array
    {
        if ($relation instanceof MorphTo || (method_exists($relation, 'isOneOfMany') && $relation->isOneOfMany())) {
            throw ValidationException::withMessages(['relation' => 'Unsupported relationship for automatic joins.']);
        }
        if ($relation instanceof MorphOneOrMany || $relation instanceof MorphToMany) {
            $type = $relation instanceof MorphToMany
                ? $relation->getQualifiedMorphTypeName()
                : $relation->getQualifiedMorphType();
            $relation->getQuery()->where($type, $relation->getMorphClass());
        }

        return match (true) {
            $relation instanceof BelongsTo => [$relation->getQualifiedForeignKeyName(), $relation->getQualifiedOwnerKeyName()],
            $relation instanceof HasOneOrManyThrough => [$relation->getQualifiedLocalKeyName(), $relation->getQualifiedFirstKeyName()],
            $relation instanceof HasOneOrMany => [$relation->getQualifiedParentKeyName(), $relation->getQualifiedForeignKeyName()],
            $relation instanceof BelongsToMany => [$relation->getQualifiedParentKeyName(), $relation->getQualifiedForeignPivotKeyName()],
            default => throw ValidationException::withMessages(['relation' => 'Unsupported relationship for automatic joins.']),
        };
    }
}

<?php

declare(strict_types=1);

namespace Vespakoen\Epi;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class Filters
{
    private const SQL = [
        'eq' => '=', 'ne' => '!=', 'gt' => '>', 'gte' => '>=',
        'lt' => '<', 'lte' => '<=', 'like' => 'like',
    ];

    public static function add(JoinNode $node, string $column, mixed $raw): void
    {
        if (is_string($raw)) {
            $raw = self::shorthand($raw);
        } elseif (is_array($raw) && array_is_list($raw)) {
            $raw = ['in' => $raw];
        }
        if (!is_array($raw) || !$raw) {
            self::invalid();
        }
        foreach ($raw as $op => $value) {
            if ($op === 'in') {
                $value = is_string($value) ? explode(',', $value) : $value;
                if (!is_array($value) || !array_is_list($value) || !$value || count($value) > 100) {
                    self::invalid();
                }
                foreach ($value as $item) {
                    self::scalar($item);
                }
            } else {
                self::scalar($value);
                if ($op === 'null') {
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($value === null) {
                        self::invalid();
                    }
                } elseif ($op !== 'contains' && !isset(self::SQL[$op])) {
                    self::invalid();
                }
            }

            $node->constrain(static function (Builder $query) use ($column, $op, $value) {
                $field = $query->qualifyColumn($column);
                match ($op) {
                    'in' => $query->whereIn($field, $value),
                    'null' => $value ? $query->whereNull($field) : $query->whereNotNull($field),
                    'contains' => $query->where($field, 'like', "%$value%"),
                    default => $query->where($field, self::SQL[$op], $value),
                };
            });
        }
    }

    private static function shorthand(string $value): array
    {
        foreach (['<=' => 'lte', '>=' => 'gte', '<>' => 'ne', '!=' => 'ne', '<' => 'lt', '>' => 'gt', '=' => 'eq'] as $prefix => $op) {
            if (str_starts_with($value, $prefix)) {
                return [$op => substr($value, strlen($prefix))];
            }
        }

        return str_starts_with($value, '%') || str_ends_with($value, '%') ? ['like' => $value] : ['eq' => $value];
    }

    private static function scalar(mixed $value): void
    {
        if (!is_string($value) || $value === '' || strlen($value) > 500) {
            self::invalid();
        }
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages(['filter' => 'Invalid filter value or operator.']);
    }
}

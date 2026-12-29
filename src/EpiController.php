<?php

declare(strict_types=1);

namespace Vespakoen\Epi;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

abstract class EpiController
{
    /** @var class-string<Model> */
    protected string $model;
    protected array $filters = [];
    protected array $sorts = [];
    protected array $includes = [];

    protected array $with = [];
    protected array $scopes = [];
    protected array $counts = [];
    protected array $aggregates = [];
    protected array $fields = [];
    protected int $perPage = 25;
    protected int $maxPerPage = 100;

    abstract protected function rules(Request $request, ?Model $record): array;

    protected function query(Request $request): Builder
    {
        return $this->model::query();
    }

    protected function serialize(Model $record): array
    {
        return $record->toArray();
    }

    protected function epi(Request $request): Epi
    {
        return Epi::for($this->query($request), $request)
            ->allowedFilters($this->filters)
            ->allowedSorts($this->sorts)
            ->allowedIncludes($this->includes, $this->with)
            ->allowedScopes($this->scopes)
            ->allowedAggregates($this->aggregates + ['count' => $this->counts])
            ->allowedFields($this->fields);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', $this->model);
        $epi = $this->epi($request);
        if (array_intersect(['skip', 'take'], array_keys($request->query()))) {
            $rows = $epi->get($this->maxPerPage);

            return response()->json(['data' => $rows->map($this->serialize(...))]);
        }
        $pages = $epi->paginate($this->perPage, $this->maxPerPage);

        return response()->json($pages->through($this->serialize(...)));
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $record = $this->find($request, $id, 'view');

        return response()->json(['data' => $this->serialize($record)]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', $this->model);

        return $this->save($request, null);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return $this->save($request, $this->find($request, $id, 'update'));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $record = $this->find($request, $id, 'delete');
        abort_unless($record->delete(), 409);

        return response()->json(null, 204);
    }

    private function find(Request $request, string $id, string $ability): Model
    {
        $query = $ability === 'view' ? $this->epi($request)->builder() : $this->query($request);
        $record = $query->where($query->qualifyColumn($query->getModel()->getRouteKeyName()), $id)->firstOrFail();
        Gate::authorize($ability, $record);

        return $record;
    }

    private function save(Request $request, ?Model $record): JsonResponse
    {
        $rules = $this->rules($request, $record);
        abort_if(!$rules, 405);
        $data = Validator::make($request->isJson() ? $request->json()->all() : $request->post(), $rules)->validated();
        $model = $record ?? new $this->model();
        abort_unless($model->fill($data)->save(), 409);

        return response()->json(['data' => $this->serialize($model)], $record ? 200 : 201);
    }
}

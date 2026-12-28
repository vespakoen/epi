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

    abstract protected function rules(Request $request, ?Model $record): array;

    protected function query(Request $request): Builder
    {
        return $this->model::query();
    }

    protected function serialize(Model $record): array
    {
        return $record->toArray();
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', $this->model);
        $query = $this->query($request);
        $options = new IndexQuery($this->filters, $this->sorts, $this->includes);
        $pages = $options->paginate($query, $request);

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
        $query = $this->query($request);
        $record = $query->where($query->getModel()->getRouteKeyName(), $id)->firstOrFail();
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

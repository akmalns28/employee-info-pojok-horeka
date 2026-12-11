<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Yajra\DataTables\Facades\DataTables;

abstract class OrganizationController extends Controller
{
    protected function relations(): array
    {
        return [];
    }

    public function index(Request $request)
    {
        $perPage = (int) $request->query('per_page', 10);
        $records = $this->query($request)->orderBy(static::NAME)->orderBy('id')
            ->paginate(in_array($perPage, [10, 25, 50, 100], true) ? $perPage : 10)->withQueryString();

        return view('organization.index', [...$this->viewData(), 'records' => $records]);
    }

    public function store(Request $request)
    {
        $this->save($request, new (static::MODEL));

        return $this->saved($request, 'Data berhasil ditambahkan.', 201);
    }

    public function edit(Request $request, string $uuid)
    {
        $record = $this->record($uuid);

        if ($request->expectsJson()) {
            return response()->json($record);
        }

        return view('organization.edit', [...$this->viewData(), 'record' => $record]);
    }

    public function update(Request $request, string $uuid)
    {
        $this->save($request, $this->record($uuid));

        return $this->saved($request, 'Data berhasil diperbarui.');
    }

    public function destroy(Request $request, string $uuid)
    {
        $record = $this->record($uuid);
        if ($this->isReferenced($record)) {
            return $this->inUse($request);
        }

        try {
            $record->delete();
        } catch (QueryException $exception) {
            if ($this->isReferenced($record)) {
                return $this->inUse($request);
            }

            throw $exception;
        }

        return $this->saved($request, 'Data berhasil dihapus.');
    }

    protected function dataTable(Request $request)
    {
        return DataTables::eloquent($this->query($request))->addIndexColumn()->toJson();
    }

    private function query(Request $request): Builder
    {
        $query = (static::MODEL)::query()->withCount(static::CHILDREN)->with($this->relations());
        $search = $request->input('search');
        $search = is_string($search) ? trim($search) : '';
        if ($search !== '') {
            $query->where(fn (Builder $items) => $this->matchSearch($items, '%'.$search.'%'));
        }

        if (in_array($request->query('status'), ['0', '1'], true)) {
            $query->where('is_active', $request->boolean('status'));
        }

        return $query;
    }

    protected function matchSearch(Builder $query, string $pattern): void
    {
        $query->whereLike(static::CODE, $pattern)->orWhereLike(static::NAME, $pattern);
    }

    private function viewData(): array
    {
        return [
            'resource' => static::RESOURCE,
            'label' => static::LABEL,
            'codeField' => static::CODE,
            'nameField' => static::NAME,
            'childCount' => static::CHILDREN[0].'_count',
        ];
    }

    private function record(string $uuid): Model
    {
        return (static::MODEL)::with($this->relations())->where('uuid', $uuid)->firstOrFail();
    }

    protected function save(Request $request, Model $record): void
    {
        $data = $request->validate([
            static::CODE => ['required', 'string', 'max:20'],
            static::NAME => ['required', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data[static::CODE] = mb_strtoupper($data[static::CODE]);

        $duplicates = $record->newQuery()->whereRaw('UPPER('.static::CODE.') = ?', [$data[static::CODE]]);
        if ($record->exists) {
            $duplicates->whereKeyNot($record->getKey());
        }
        if ($duplicates->exists()) {
            $this->duplicateCode();
        }

        try {
            $record->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            $this->duplicateCode();
        }
    }

    private function duplicateCode(): never
    {
        throw ValidationException::withMessages([static::CODE => 'Kode ini sudah digunakan.']);
    }

    private function isReferenced(Model $record): bool
    {
        foreach (static::CHILDREN as $relationship) {
            if ($record->{$relationship}()->exists()) {
                return true;
            }
        }

        return false;
    }

    private function inUse(Request $request)
    {
        $message = static::LABEL.' tidak dapat dihapus karena masih digunakan.';

        return $request->expectsJson()
            ? response()->json(['success' => false, 'message' => $message], 422)
            : back()->with('error', $message);
    }

    private function saved(Request $request, string $message, int $status = 200)
    {
        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $message], $status)
            : redirect()->route(static::RESOURCE.'.index')->with('success', $message);
    }
}

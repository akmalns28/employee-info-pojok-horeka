<?php

namespace App\Http\Controllers;

use App\Models\Departemen;
use App\Models\Divisi;
use Illuminate\Http\Request;

class DivisiController extends OrganizationController
{
    protected const RESOURCE = 'divisi';

    protected const LABEL = 'Divisi';

    protected const MODEL = Divisi::class;

    protected const CODE = 'kode_divisi';

    protected const NAME = 'nama_divisi';

    protected const CHILDREN = ['karyawans'];

    protected const PARENT = [
        'field' => 'uuid_departemen',
        'relation' => 'departemen',
        'model' => Departemen::class,
        'name' => 'departemen',
        'label' => 'Departemen',
    ];

    public function index(Request $request)
    {
        return redirect()->route('departemen.index', ['uuid' => $request->query('uuid_departemen')]);
    }

    public function edit(Request $request, string $uuid)
    {
        if ($request->expectsJson()) {
            return parent::edit($request, $uuid);
        }

        $division = Divisi::where('uuid', $uuid)->firstOrFail();

        return redirect()->route('departemen.edit', $division->uuid_departemen);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Posisi;
use Illuminate\Http\Request;

class PosisiController extends OrganizationController
{
    protected const RESOURCE = 'posisi';
    protected const LABEL = 'Posisi';
    protected const MODEL = Posisi::class;
    protected const CODE = 'kode_posisi';
    protected const NAME = 'nama_posisi';
    protected const CHILDREN = ['karyawans'];

    public function getAllPosisi(Request $request)
    {
        return $this->dataTable($request);
    }
}

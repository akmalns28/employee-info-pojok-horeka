<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Yajra\DataTables\EloquentDataTable;

class ManagementTable
{
    public static function respond(
        Request $request,
        Builder $query,
        EloquentDataTable $table,
        string $filename,
        array $headings,
        callable $row,
    ) {
        if (! $request->boolean('export')) {
            $request->merge(['length' => max(1, min(100, $request->integer('length') ?: 10))]);

            return $table->toJson();
        }

        $table->skipPaging()->prepareQuery();
        $query->orderBy($query->getModel()->getQualifiedKeyName());

        return response()->streamDownload(function () use ($query, $headings, $row) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headings, escape: '');

            foreach ($query->lazy(500) as $record) {
                $cells = array_map(function ($value) {
                    $value = (string) $value;

                    return preg_match('/^[\x00-\x20]*[=+\-@]|^[\t\r\n]/', $value) ? "'".$value : $value;
                }, $row($record));
                fputcsv($output, $cells, escape: '');
            }

            fclose($output);
        }, $filename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    public static function fullName(EloquentDataTable $table, string $source): EloquentDataTable
    {
        return $table
            ->addColumn('full_name', fn ($record) => trim($record->nama_depan.' '.$record->nama_belakang))
            ->filterColumn('full_name', function ($query, $keyword) use ($source) {
                foreach (preg_split('/\s+/', trim($keyword), -1, PREG_SPLIT_NO_EMPTY) as $part) {
                    $query->where(fn ($names) => $names->whereLike($source.'.nama_depan', '%'.$part.'%')
                        ->orWhereLike($source.'.nama_belakang', '%'.$part.'%'));
                }
            })
            ->orderColumn('full_name', fn ($query, $direction) => $query
                ->orderBy($source.'.nama_depan', $direction)->orderBy($source.'.nama_belakang', $direction));
    }
}

<?php

namespace App\Http\Controllers;

use App\Imports\KaryawanImport;
use App\Imports\KaryawanImportValidator;
use App\Models\Departemen;
use App\Models\Divisi;
use App\Models\Karyawan;
use App\Models\Posisi;
use Endroid\QrCode\Bacon\MatrixFactory;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\HeaderUtils;
use ZipArchive;

class KaryawanController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $this->checkPermission('karyawan.view');

        $divisi = Divisi::with('departemen')->orderBy('nama_divisi')->get();
        $departemen = Departemen::orderBy('departemen')->get();
        $posisi = Posisi::orderBy('nama_posisi')->orderBy('kode_posisi')->get();
        $isEmployeeAdmin = $request->user()->hasAnyRole(['admin', 'super admin']);
        $query = Karyawan::with(['divisi.departemen', 'posisi']);
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nip', 'like', '%' . $search . '%')
                    ->orWhere('nama_depan', 'like', '%' . $search . '%')
                    ->orWhere('nama_belakang', 'like', '%' . $search . '%')
                    ->orWhere('no_hp', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%');
            });
        }
        if ($request->filled('divisi_uuid') && $request->divisi_uuid !== 'all') {
            $query->where('divisi_uuid', $request->divisi_uuid);
        }
        if ($request->filled('departemen_uuid') && $request->departemen_uuid !== 'all') {
            $query->whereHas('divisi', fn ($divisions) => $divisions->where('uuid_departemen', $request->departemen_uuid));
        }
        if ($request->filled('uuid_posisi') && $request->uuid_posisi !== 'all') {
            $query->where('uuid_posisi', $request->uuid_posisi);
        }
        if (in_array($request->query('status'), ['0', '1'], true)) {
            $query->where('status', $request->boolean('status'));
        }
        $perPage = (int) $request->get('per_page', 10);
        if (!in_array($perPage, [10, 25, 50, 100])) {
            $perPage = 10;
        }
        $karyawans = $query->latest()->orderByDesc('id')->paginate($perPage)->withQueryString();

        return view('karyawan.index', compact('karyawans', 'divisi', 'posisi', 'departemen', 'isEmployeeAdmin'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->checkPermission('karyawan.create');
        $data = $this->employeeData($request);
        $this->saveEmployee($request, new Karyawan, $data);

        return $request->expectsJson()
            ? response()->json(['message' => 'Data berhasil ditambahkan.'], 201)
            : back()->with('success', 'Data berhasil ditambahkan.');
    }


    /**
     * Display the specified resource.
     */
    public function show(string $nip)
    {
        $this->checkPermission('karyawan.detail');
        $karyawan = Karyawan::with(['divisi.departemen', 'posisi'])
            ->where('nip', $nip)
            ->firstOrFail();
        return response()->json([
            'uuid' => $karyawan->uuid,
            'nama_depan' => $karyawan->nama_depan,
            'nama_belakang' => $karyawan->nama_belakang,
            'nip' => $karyawan->nip,
            'email' => $karyawan->email,
            'no_hp' => $karyawan->no_hp,
            'jenis_kelamin' => $karyawan->jenis_kelamin,
            'tempat_lahir' => $karyawan->tempat_lahir,
            'tgl_lahir' => $karyawan->tgl_lahir,
            'alamat' => $karyawan->alamat,
            'status' => $karyawan->status,
            'departemen' => $karyawan->divisi?->departemen?->departemen ?? '-',
            'divisi' => $karyawan->divisi?->nama_divisi ?? '-',
            'posisi' => $karyawan->posisi?->nama_posisi ?? '-',
            'avatar' => $karyawan->avatar ? asset('storage/' . $karyawan->avatar) : 'https://ui-avatars.com/api/?name=' . urlencode($karyawan->nama_depan . ' ' . $karyawan->nama_belakang) . '&background=1e3a8a&color=ffffff&size=256&bold=true',
            'qr_code' => route('karyawan.qrCode', $karyawan->uuid),
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $uuid)
    {
        $this->checkPermission('karyawan.edit');
        $karyawan = Karyawan::with('divisi')->where('uuid', $uuid)->firstOrFail();
        return response()->json([
            'uuid' => $karyawan->uuid,
            'nama_depan' => $karyawan->nama_depan,
            'nama_belakang' => $karyawan->nama_belakang,
            'email' => $karyawan->email,
            'nip' => $karyawan->nip,
            'no_hp' => $karyawan->no_hp,
            'jenis_kelamin' => $karyawan->jenis_kelamin,
            'tempat_lahir' => $karyawan->tempat_lahir,
            'tgl_lahir' => $karyawan->tgl_lahir,
            'alamat' => $karyawan->alamat,
            'status' => $karyawan->status,
            'departemen_uuid' => $karyawan->divisi->uuid_departemen,
            'divisi_uuid' => $karyawan->divisi_uuid,
            'uuid_posisi' => $karyawan->uuid_posisi,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $uuid)
    {
        $this->checkPermission('karyawan.edit');
        $employee = Karyawan::where('uuid', $uuid)->firstOrFail();
        $this->saveEmployee($request, $employee, $this->employeeData($request, $employee));

        return response()->json(['message' => 'Data karyawan berhasil diperbarui.']);
    }

    private function employeeData(Request $request, ?Karyawan $employee = null): array
    {
        $id = $employee?->id;
        $data = $request->validate([
            'departemen_uuid' => ['required', 'uuid', 'exists:departemens,uuid'],
            'divisi_uuid' => ['required', 'uuid', 'exists:divisis,uuid'],
            'uuid_posisi' => ['required', 'uuid', 'exists:posisis,uuid'],
            'nip' => ['required', 'string', 'max:50', Rule::unique('karyawans', 'nip')->ignore($id)],
            'nama_depan' => ['required', 'string', 'max:100'],
            'nama_belakang' => ['nullable', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:100', Rule::unique('karyawans', 'email')->ignore($id)],
            'no_hp' => [$employee && $employee->no_hp === null ? 'nullable' : 'required', 'string', 'max:20', Rule::unique('karyawans', 'no_hp')->ignore($id)],
            'jenis_kelamin' => ['nullable', 'in:laki-laki,perempuan'],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tgl_lahir' => ['nullable', 'date'],
            'alamat' => ['nullable', 'string'],
            'status' => ['required', 'boolean'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $division = Divisi::with('departemen')->where('uuid', $data['divisi_uuid'])->first();
        if (! $division || $division->uuid_departemen !== $data['departemen_uuid']) {
            throw ValidationException::withMessages(['divisi_uuid' => 'Divisi harus berada di departemen yang dipilih.']);
        }
        if ($employee?->divisi_uuid !== $division->uuid && (! $division->is_active || ! $division->departemen->is_active)) {
            throw ValidationException::withMessages(['divisi_uuid' => 'Pilih divisi dan departemen yang aktif.']);
        }
        if ($employee?->uuid_posisi !== $data['uuid_posisi']
            && ! Posisi::where('uuid', $data['uuid_posisi'])->where('is_active', true)->exists()
        ) {
            throw ValidationException::withMessages(['uuid_posisi' => 'Pilih posisi yang aktif.']);
        }

        unset($data['departemen_uuid'], $data['avatar']);

        return $data;
    }

    private function saveEmployee(Request $request, Karyawan $employee, array $data): void
    {
        $oldAvatar = $employee->avatar;
        $newAvatar = null;
        $disk = Storage::disk('public');

        try {
            if ($request->hasFile('avatar')) {
                $newAvatar = $request->file('avatar')->store('karyawan/avatar', 'public');
                if (! $newAvatar) {
                    throw new \RuntimeException('Gagal menyimpan foto karyawan.');
                }
                $data['avatar'] = $newAvatar;
            }
            $employee->fill($data)->save();
        } catch (\Throwable $exception) {
            if ($newAvatar) {
                $disk->delete($newAvatar);
            }
            throw $exception;
        }

        if ($newAvatar && $oldAvatar && ! Karyawan::where('avatar', $oldAvatar)->exists()) {
            $disk->delete($oldAvatar);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $uuid)
    {
        $this->checkPermission('karyawan.delete');
        $this->deleteEmployees([$uuid]);

        return response()->json(['success' => 'Data berhasil dihapus.']);
    }

    public function bulkDestroy(Request $request)
    {
        $this->checkPermission('karyawan.delete');
        $validated = $request->validate([
            'uuids' => ['required', 'array', 'min:1'],
            'uuids.*' => ['required', 'uuid', 'distinct', 'exists:karyawans,uuid'],
        ]);

        $total = $this->deleteEmployees($validated['uuids']);

        return response()->json(['success' => true, 'message' => $total.' data karyawan berhasil dihapus.']);
    }

    private function deleteEmployees(array $uuids): int
    {
        return DB::transaction(function () use ($uuids) {
            $employees = Karyawan::whereIn('uuid', $uuids)->lockForUpdate()->get();
            abort_if($employees->count() !== count($uuids), 404);

            if ($employees->contains(fn (Karyawan $employee) => $employee->user_uuid !== null)) {
                throw ValidationException::withMessages(['user_uuid' => 'Lepaskan akun pengguna sebelum menghapus karyawan.']);
            }

            return Karyawan::whereKey($employees->modelKeys())->delete();
        });
    }


    public function idCard(Request $request, string $slug)
    {
        $query = Karyawan::query()->where('status', true);
        $legacyUuid = $request->query('employee');
        if ($legacyUuid !== null) {
            abort_unless(is_string($legacyUuid) && Str::isUuid($legacyUuid), 404);
            $employee = $query->where('uuid', $legacyUuid)->firstOrFail(['uuid', 'slug_nama', 'nama_depan', 'nama_belakang']);
            $originalSlug = Str::before($employee->slug_nama, '--');
            $legacySlug = Str::slug($employee->nama_lengkap);
            abort_unless(in_array($slug, [$employee->slug_nama, $originalSlug, $legacySlug, $employee->uuid], true), 404);

            return redirect()->away($employee->idCardUrl());
        }

        $employee = $query->with(['divisi.departemen', 'posisi'])->where('slug_nama', $slug)->firstOrFail([
            'slug_nama', 'nama_depan', 'nama_belakang', 'uuid_posisi', 'divisi_uuid', 'avatar', 'status',
        ]);

        return response()
            ->view('karyawan.id-card', [
                'card' => $this->idCardData($employee),
                'loginUrl' => route('karyawan.idCardLogin', $employee->slug_nama),
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function idCardLogin(Request $request, string $slug)
    {
        $employee = Karyawan::query()->where('slug_nama', $slug)->where('status', true)->firstOrFail(['uuid']);
        if ($request->user()) {
            return redirect()->route('karyawan.idCardDetail', $employee->uuid);
        }

        $request->session()->put('url.intended', route('karyawan.idCardDetail', $employee->uuid, absolute: false));

        return redirect()->route('keycloak.redirect');
    }

    public function idCardDetail(Request $request, string $uuid)
    {
        $employee = $this->idCardEmployees($request)->with(['divisi.departemen', 'posisi'])
            ->where('uuid', $uuid)->firstOrFail();

        return response()
            ->view('karyawan.id-card-detail', [
                'card' => [
                    ...$this->idCardData($employee),
                    'nip' => $employee->nip,
                    'email' => $employee->email,
                    'phone' => $employee->no_hp,
                    'gender' => Str::title(str_replace('-', ' ', $employee->jenis_kelamin ?? '')),
                    'birthplace' => $employee->tempat_lahir,
                    'birthdate' => $employee->tgl_lahir ? Carbon::parse($employee->tgl_lahir)->locale('id')->translatedFormat('d F Y') : null,
                    'address' => $employee->alamat,
                    'qr' => 'data:image/png;base64,'.base64_encode($this->qrPng($employee)),
                ],
                'publicUrl' => $employee->idCardUrl(),
                'qrDownloadUrl' => route('karyawan.downloadQr', $employee->uuid),
                'pdfFilename' => $employee->nip.'-'.$employee->slug_nama.'.pdf',
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function idCardEmployees(Request $request): Builder
    {
        $user = $request->user();
        $query = Karyawan::query();
        if ($user->cannot('karyawan.detail')) {
            $this->checkPermission('karyawan.id card');
            $query->where('user_uuid', $user->uuid);
        }

        return $query;
    }

    private function idCardData(Karyawan $employee): array
    {
        return [
            'name' => $employee->nama_lengkap,
            'position' => $employee->posisi?->nama_posisi,
            'department' => $employee->divisi?->departemen?->departemen,
            'division' => $employee->divisi?->nama_divisi,
            'photo' => $this->idCardPhoto($employee),
            'active' => $employee->status,
        ];
    }

    private function idCardPhoto(Karyawan $employee): string
    {
        if ($employee->avatar) {
            $photo = Storage::disk('public')->get($employee->avatar);
            $image = $photo ? @getimagesizefromstring($photo) : false;
            if ($image) {
                return 'data:'.$image['mime'].';base64,'.base64_encode($photo);
            }
        }

        return 'data:image/svg+xml;base64,'.base64_encode(file_get_contents(public_path('assets/static/avatars/default.svg')));
    }

    public function qrCode(string $uuid)
    {
        $this->checkPermission('karyawan.detail');
        $employee = Karyawan::where('uuid', $uuid)->firstOrFail();

        return response($this->qrPng($employee), 200, ['Content-Type' => 'image/png']);
    }

    public function downloadQr(Request $request, string $uuid)
    {
        $employee = $this->idCardEmployees($request)->where('uuid', $uuid)->firstOrFail(['slug_nama']);

        return response($this->qrExportPng($employee), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $this->qrFilename($employee)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function qrFilename(Karyawan $employee): string
    {
        return 'QR-'.$employee->slug_nama.'.png';
    }

    private function qrExportPng(Karyawan $employee): string
    {
        $url = $employee->idCardUrl();
        $size = 2048;
        $quietZoneModules = 4;
        $symbol = new QrCode(data: $url, errorCorrectionLevel: ErrorCorrectionLevel::High);
        $moduleCount = (new MatrixFactory)->create($symbol)->getBlockCount();
        $modulePixels = intdiv($size, $moduleCount + 2 * $quietZoneModules);
        $margin = intdiv($size - $moduleCount * $modulePixels, 2);

        // Margin mode puts an odd leftover pixel in the quiet zone while keeping the grid at 1:1 scale.
        $qr = new QrCode(
            data: $url,
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: $size - 2 * $margin,
            margin: $margin,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
            backgroundColor: new Color(255, 255, 255, 127),
        );
        return (new PngWriter)->write($qr, options: [PngWriter::WRITER_OPTION_NUMBER_OF_COLORS => null])->getString();
    }

    private function qrPng(Karyawan $employee): string
    {
        return (new PngWriter)->write(new QrCode(data: $employee->idCardUrl(), size: 300, margin: 60))->getString();
    }

    public function import(Request $request)
    {
        $this->checkPermission('karyawan.import');

        $request->validate(
            [
                'file' => 'required|mimes:xlsx,xls,csv|max:5120',
            ],
            [
                'file.required' => 'File wajib diupload.',
                'file.mimes' => 'File harus berformat xlsx, xls, atau csv.',
                'file.max' => 'Ukuran file maksimal 5MB.',
            ],
        );

        try {
            $import = new KaryawanImport();
            Excel::import($import, $request->file('file'));

            $messages = [];

            if ($import->insertCount > 0) {
                $messages[] = "{$import->insertCount} data baru ditambahkan";
            }

            if ($import->updateCount > 0) {
                $messages[] = "{$import->updateCount} data berhasil diperbarui";
            }

            if (count($import->errors) > 0) {
                $errorText = collect($import->errors)
                    ->map(function ($error) {
                        return 'Baris ' . $error['row'] . ': ' . implode(', ', $error['messages']);
                    })
                    ->implode(' | ');

                return redirect()
                    ->back()
                    ->with('warning', implode(', ', $messages) . '. Sebagian data gagal diimport: ' . $errorText);
            }

            return redirect()
                ->back()
                ->with('success', implode(', ', $messages) ?: 'Data karyawan berhasil diimport.');
        } catch (\Throwable $th) {
            return redirect()
                ->back()
                ->with('error', 'Gagal import data: ' . $th->getMessage());
        }
    }

    public function testImport(Request $request)
    {
        $this->checkPermission('karyawan.import');

        $request->validate(
            [
                'file' => 'required|mimes:xlsx,xls,csv|max:5120',
            ],
            [
                'file.required' => 'File wajib dipilih.',

                'file.mimes' => 'File harus berformat xlsx, xls, atau csv.',

                'file.max' => 'Ukuran file maksimal 5MB.',
            ],
        );

        try {
            /*
        |--------------------------------------------------------------------------
        | Jalankan Validator
        |--------------------------------------------------------------------------
        |
        | Class ini TIDAK melakukan create/update.
        |
        */

            $validator = new KaryawanImportValidator();

            Excel::import($validator, $request->file('file'));

            /*
        |--------------------------------------------------------------------------
        | Hasil
        |--------------------------------------------------------------------------
        */

            return response()->json([
                'success' => $validator->isValid(),

                'message' => $validator->isValid() ? 'File berhasil divalidasi dan siap diimport.' : 'File masih memiliki data yang harus diperbaiki.',

                'summary' => [
                    'total' => count($validator->preview),

                    'valid' => $validator->validRows,

                    'error' => count($validator->errors),

                    'insert' => $validator->insertCount,

                    'update' => $validator->updateCount,

                    'warning' => count($validator->warnings),
                ],

                'errors' => $validator->errors,

                'warnings' => $validator->warnings,

                'preview' => $validator->preview,
            ]);
        } catch (\Throwable $th) {
            return response()->json(
                [
                    'success' => false,

                    'message' => 'Gagal membaca file: ' . $th->getMessage(),
                ],
                422,
            );
        }
    }

    public function exportQrCode(Request $request)
    {
        $this->checkPermission('karyawan.detail');

        $nips = $this->selectedQrNips($request);
        if ($nips === []) {
            return back()->with('error', 'Pilih minimal satu karyawan untuk export.');
        }

        $karyawans = Karyawan::with(['divisi.departemen', 'posisi'])
            ->whereIn('nip', $nips)
            ->get()
            ->sortBy(function ($karyawan) use ($nips) {
                return array_search($karyawan->nip, $nips);
            })
            ->values();

        return view('karyawan.export-qrcode', [
            'karyawans' => $karyawans,
            'selectedNips' => $nips,
        ]);
    }

    public function exportQrCodeZip(Request $request)
    {
        $this->checkPermission('karyawan.detail');
        $request->validate(['all' => ['sometimes', 'boolean']]);

        if ($request->boolean('all')) {
            $karyawans = Karyawan::select('id', 'slug_nama')->lazyById();
        } else {
            $nips = $this->selectedQrNips($request);
            if ($nips === []) {
                return back()->with('error', 'Pilih minimal satu karyawan untuk export.');
            }
            $order = array_flip($nips);
            $karyawans = Karyawan::whereIn('nip', $nips)->get(['nip', 'slug_nama'])
                ->sortBy(fn (Karyawan $employee) => $order[$employee->nip] ?? count($order));
        }

        if ($karyawans->isEmpty()) {
            return back()->with('error', 'Data karyawan tidak ditemukan.');
        }

        $zipPath = @tempnam(sys_get_temp_dir(), 'employee-qr-');
        if ($zipPath === false) {
            return back()->with('error', 'Gagal membuat file ZIP.');
        }

        $zip = new ZipArchive;
        try {
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return back()->with('error', 'Gagal membuat file ZIP.');
            }

            foreach ($karyawans as $employee) {
                if (! $zip->addFromString($this->qrFilename($employee), $this->qrExportPng($employee))) {
                    throw new \RuntimeException('Gagal menambahkan QR ke file ZIP.');
                }
            }
            if ($zip->numFiles === 0) {
                return back()->with('error', 'Data karyawan tidak ditemukan.');
            }
            if (! $zip->close()) {
                throw new \RuntimeException('Gagal menyimpan file ZIP.');
            }

            clearstatcache(true, $zipPath);
            $response = response()->download($zipPath, 'qrcode-karyawan-'.now()->format('YmdHis').'.zip')
                ->deleteFileAfterSend(true);
            $response->headers->set('Content-Type', 'application/zip');
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'Gagal membuat file ZIP.');
        } finally {
            if (! isset($response)) {
                unset($zip);
                if (is_file($zipPath)) {
                    unlink($zipPath);
                }
            }
        }
    }

    private function selectedQrNips(Request $request): array
    {
        $data = $request->validate(['selected_nips' => ['required', 'string']]);
        $nips = json_decode($data['selected_nips'], true);
        if (! is_array($nips) || ! array_is_list($nips) || collect($nips)->contains(fn ($nip) => ! is_string($nip) && ! is_int($nip))) {
            return [];
        }

        return array_values(array_unique(array_map('strval', $nips)));
    }
}

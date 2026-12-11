<?php

namespace Tests\Feature;

use App\Imports\KaryawanImport;
use App\Imports\KaryawanImportValidator;
use App\Models\Departemen;
use App\Models\Divisi;
use App\Models\Karyawan;
use App\Models\Posisi;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Endroid\QrCode\Bacon\MatrixFactory;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class OrganizationManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['services.keycloak.base_url' => 'https://sso.example.test', 'services.keycloak.realm' => 'company-dev']);
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    }

    public function test_admin_manages_departments_with_multiple_divisions_and_independent_positions(): void
    {
        $this->signIn('admin');
        $departmentData = ['kode_departemen' => 'ops', 'departemen' => 'Operations', 'is_active' => true];
        $field = ['kode_divisi' => 'field', 'nama_divisi' => 'Field', 'is_active' => true];
        $office = ['kode_divisi' => 'office', 'nama_divisi' => 'Office', 'is_active' => true];

        $this->postJson(route('departemen.store'), [...$departmentData, 'divisions' => [$field, $field]])
            ->assertUnprocessable()->assertJsonValidationErrors('divisions.0.kode_divisi');
        $this->assertDatabaseEmpty('departemens');

        $this->postJson(route('departemen.store'), [...$departmentData, 'divisions' => [$field, $office]])->assertCreated();
        $this->postJson(route('departemen.store'), $departmentData)->assertUnprocessable()->assertJsonValidationErrors('kode_departemen');
        $department = Departemen::sole();
        $division = $department->divisis()->where('kode_divisi', 'FIELD')->sole();
        $officeDivision = $department->divisis()->where('kode_divisi', 'OFFICE')->sole();
        $otherDivision = $this->division('FIN');

        $positionData = ['kode_posisi' => 'staff', 'nama_posisi' => 'Staff', 'is_active' => true];
        $this->postJson(route('posisi.store'), $positionData)->assertCreated();
        $position = Posisi::sole();
        $this->postJson(route('posisi.store'), $positionData)->assertUnprocessable()->assertJsonValidationErrors('kode_posisi');
        Karyawan::create($this->employeeData($position, $division));

        $url = route('departemen.update', $department->uuid);
        $this->putJson($url, [...$departmentData, 'departemen' => 'Rolled back', 'divisions' => [$office]])
            ->assertUnprocessable()->assertJsonValidationErrors('divisions');
        $this->assertSame('Operations', $department->fresh()->departemen);
        $this->assertDatabaseCount('divisis', 3);
        $this->putJson($url, [...$departmentData, 'divisions' => [[...$field, 'uuid' => $otherDivision->uuid]]])
            ->assertUnprocessable()->assertJsonValidationErrors('divisions.0.uuid');

        $this->putJson($url, [...$departmentData, 'departemen' => 'Operations Updated', 'divisions' => [
            [...$field, 'uuid' => $division->uuid, 'kode_divisi' => 'office', 'nama_divisi' => 'Field Updated'],
            [...$office, 'uuid' => $officeDivision->uuid, 'kode_divisi' => 'field'],
        ]])->assertOk();
        $this->assertSame('OFFICE', $division->fresh()->kode_divisi);
        $this->assertSame('FIELD', $officeDivision->fresh()->kode_divisi);
        $this->putJson($url, [...$departmentData, 'departemen' => 'Operations Updated', 'divisions' => [
            [...$field, 'uuid' => $division->uuid, 'kode_divisi' => 'office', 'nama_divisi' => 'Field Updated'],
        ]])->assertOk();
        $this->assertModelMissing($officeDivision);
        $this->get(route('departemen.index'))->assertOk()->assertSeeText('Field Updated')
            ->assertSee('modal-dialog-scrollable')->assertSee('data-division-template');
        $this->get(route('departemen.index', ['search' => 'Field Updated']))->assertOk()
            ->assertSeeText('Operations Updated')->assertDontSeeText('FIN Department');
        $this->get(route('departemen.edit', $department->uuid))->assertOk()->assertSeeText('Digunakan');
        $this->get(route('divisi.index'))->assertRedirect(route('departemen.index'));
        $this->deleteJson(route('departemen.destroy', $department->uuid))->assertUnprocessable();

        $this->putJson(route('posisi.update', $position->uuid), [...$positionData, 'is_active' => false])->assertOk();
        $this->get(route('posisi.index', ['status' => '0', 'search' => 'staff']))->assertOk()->assertViewHas(
            'records', fn ($records) => $records->total() === 1 && $records->first()->is($position)
        );
        $this->get(route('posisi.edit', $position->uuid))->assertOk()->assertSeeText('Nonaktif');
        $this->deleteJson(route('posisi.destroy', $position->uuid))->assertUnprocessable();
    }

    public function test_employee_crud_keeps_division_independent_of_position_and_preserves_linked_user(): void
    {
        $this->signIn('admin');
        $division = $this->division('OPS');
        $otherDivision = $this->division('FIN');
        $position = $this->position();
        $otherPosition = $this->position('MGR');
        $user = $this->user('employee@example.test');
        $data = $this->employeeData($position, $division);

        $this->postJson(route('karyawan.store'), [...$data, 'departemen_uuid' => $otherDivision->uuid_departemen])
            ->assertUnprocessable()->assertJsonValidationErrors('divisi_uuid');
        $this->postJson(route('karyawan.store'), [...$data, 'nip' => 123])
            ->assertUnprocessable()->assertJsonValidationErrors('nip');
        $this->postJson(route('karyawan.store'), [...$data, 'user_uuid' => 'ignored'])->assertCreated();
        $employee = Karyawan::sole();
        $this->assertSame('000123', $employee->nip);
        $this->assertNull($employee->user_uuid);
        $employee->user()->associate($user)->save();
        $this->get(route('karyawan.index'))->assertOk()->assertSee('id="new_departemen_uuid"', false)
            ->assertSee('id="edit_uuid_posisi"', false)->assertDontSee('name="user_uuid"', false);
        $this->getJson(route('karyawan.show', '000123'))->assertOk()
            ->assertJsonPath('departemen', 'OPS Department')
            ->assertJsonPath('qr_code', route('karyawan.qrCode', $employee->uuid));
        $this->getJson(route('karyawan.edit', $employee->uuid))->assertOk()
            ->assertJsonPath('departemen_uuid', $division->uuid_departemen)->assertJsonMissingPath('user_uuid');

        $this->putJson(route('karyawan.update', $employee->uuid), $this->employeeData($otherPosition, $division, [
            'status' => false,
            'nama_depan' => 'Updated Employee',
            'user_uuid' => null,
        ]))->assertOk();
        $employee->refresh();
        $this->assertSame($division->uuid, $employee->divisi_uuid);
        $this->assertSame($otherPosition->uuid, $employee->uuid_posisi);
        $this->assertSame('employee', $employee->slug_nama);
        $this->assertFalse($employee->status);
        $this->assertTrue($employee->user->is($user));
        $this->assertFalse($user->fresh()->hasActiveAccount());
        $this->get(route('karyawan.idCard', $employee->slug_nama))->assertNotFound();

        $this->deleteJson(route('karyawan.destroy', $employee->uuid))->assertUnprocessable()->assertJsonValidationErrors('user_uuid');
        $this->putJson(route('karyawan.update', $employee->uuid), $this->employeeData($otherPosition, $otherDivision))->assertOk();
        $this->assertSame($user->uuid, $employee->fresh()->user_uuid);
        $employee->user()->dissociate()->save();
        $this->deleteJson(route('karyawan.destroy', $employee->uuid))->assertOk();
        $this->assertDatabaseEmpty('karyawans');
        $this->assertModelExists($user);
    }

    public function test_employee_filters_search_and_paginate(): void
    {
        $this->signIn('admin');
        $division = $this->division('OPS');
        $otherDivision = $this->division('FIN');
        $position = $this->position();
        foreach (range(1, 12) as $number) {
            Karyawan::create([
                'uuid_posisi' => $position->uuid, 'divisi_uuid' => $division->uuid, 'nip' => sprintf('%06d', $number),
                'nama_depan' => 'Field Employee '.$number, 'email' => "field{$number}@example.test", 'status' => false,
            ]);
        }
        Karyawan::create([
            'uuid_posisi' => $position->uuid, 'divisi_uuid' => $otherDivision->uuid, 'nip' => 'FIN-1',
            'nama_depan' => 'Field Excluded Employee', 'email' => 'excluded@example.test', 'status' => false,
        ]);

        $this->get(route('karyawan.index', [
            'departemen_uuid' => $division->uuid_departemen, 'divisi_uuid' => $division->uuid,
            'uuid_posisi' => $position->uuid, 'status' => '0', 'search' => 'Field', 'page' => '2',
        ]))->assertOk()->assertViewHas('karyawans', fn ($records) => $records->total() === 12 && $records->count() === 2)
            ->assertDontSeeText('Excluded Employee');
    }

    public function test_database_restricts_position_deletion_and_allows_independent_division_change(): void
    {
        $division = $this->division('OPS');
        $otherDivision = $this->division('FIN');
        $position = $this->position();
        $employee = Karyawan::create($this->employeeData($position, $division));

        $employee->update(['divisi_uuid' => $otherDivision->uuid]);
        $this->assertSame($otherDivision->uuid, $employee->fresh()->divisi_uuid);
        $this->assertSame($position->uuid, $employee->fresh()->uuid_posisi);

        $this->expectException(QueryException::class);
        DB::table('posisis')->where('uuid', $position->uuid)->delete();
    }

    public function test_only_admins_manage_master_data_and_employee_records(): void
    {
        $user = $this->signIn('employee');
        $user->givePermissionTo(['departemen.view', 'posisi.view', 'karyawan.view', 'karyawan.create', 'karyawan.edit', 'karyawan.delete', 'karyawan.import']);

        foreach (['departemen', 'posisi'] as $resource) {
            $this->get(route($resource.'.index'))->assertForbidden();
            $this->postJson(route($resource.'.store'), [])->assertForbidden();
        }
        $this->postJson(route('karyawan.store'), [])->assertForbidden();
        $this->deleteJson(route('karyawan.bulkDestroy'), [])->assertForbidden();
        $this->postJson(route('karyawan.import.test'), [])->assertForbidden();
        $this->get(route('karyawan.index'))->assertOk()->assertDontSee('id="newEmployeeForm"', false);
    }

    public function test_import_resolves_positions_globally_and_allows_duplicate_names(): void
    {
        $this->signIn('admin');
        $division = $this->division('OPS');
        $inactiveDivision = $this->division('FIN');
        $inactiveDivision->update(['is_active' => false]);
        $position = $this->position();
        foreach (['TECH-A', 'TECH-B'] as $code) {
            Posisi::create(['kode_posisi' => $code, 'nama_posisi' => 'Technician']);
        }
        $this->postJson(route('karyawan.store'), $this->employeeData($position, $inactiveDivision))
            ->assertUnprocessable()->assertJsonValidationErrors('divisi_uuid');

        $row = [
            'nip' => '000005', 'nama_depan' => 'Imported', 'email' => 'imported@example.test', 'no_hp' => '08123456789',
            'divisi' => 'FIELD', 'posisi' => 'STAFF', 'departemen' => 'OPS',
        ];
        $ambiguousPosition = new KaryawanImportValidator;
        $ambiguousPosition->collection(collect([collect([...$row, 'posisi' => 'Technician'])]));
        $this->assertFalse($ambiguousPosition->isValid());

        $rows = collect([
            collect($row),
            collect([...$row, 'nip' => '000006', 'email' => 'imported2@example.test', 'no_hp' => '08123456790']),
        ]);
        $preview = new KaryawanImportValidator;
        $preview->collection($rows);
        $this->assertTrue($preview->isValid());

        $import = new KaryawanImport;
        $import->collection($rows);
        $this->assertSame(2, $import->insertCount);
        $this->assertDatabaseHas('karyawans', ['nip' => '000005', 'uuid_posisi' => $position->uuid, 'divisi_uuid' => $division->uuid]);
        $this->assertSame(2, Karyawan::distinct()->count('slug_nama'));
    }

    public function test_detail_and_print_generate_qr_codes_for_the_canonical_public_url(): void
    {
        $this->signIn('admin');
        $employee = Karyawan::create($this->employeeData($this->position(), $this->division('OPS')));
        $qrRoute = route('karyawan.qrCode', $employee->uuid);
        foreach (['http://localhost:8000', 'https://employees.example.test'] as $origin) {
            config(['app.url' => $origin.'/']);
            $url = $origin.'/id-card/employee';
            $qr = (new PngWriter)->write(new QrCode(data: $url, size: 300, margin: 60))->getString();
            $this->assertSame($url, $employee->idCardUrl());
            $this->assertSame($qr, $this->get($qrRoute)->assertOk()->assertHeader('Content-Type', 'image/png')->getContent());
        }
        $payload = ['selected_nips' => json_encode([$employee->nip])];
        $this->post(route('karyawan.exportQrCode'), $payload)->assertOk()
            ->assertSee($qrRoute)->assertSeeText('Download PNG ZIP');
    }

    public function test_selected_and_all_qr_archives_contain_unique_pngs_identical_to_single_downloads(): void
    {
        $this->signIn('admin');
        config(['app.url' => 'https://employees.example.test']);
        $position = $this->position();
        $division = $this->division('OPS');
        $first = Karyawan::create($this->employeeData($position, $division));
        $second = Karyawan::create($this->employeeData($position, $division, [
            'nip' => '000124', 'email' => 'second@example.test', 'no_hp' => '08123456790',
        ]));
        $third = Karyawan::create($this->employeeData($position, $this->division('FIN'), [
            'nama_depan' => 'Another Employee', 'nip' => '000125', 'email' => 'third@example.test', 'no_hp' => '08123456791',
        ]));
        $this->get(route('karyawan.index'))->assertOk()
            ->assertSeeText(['Unduh ZIP Terpilih', 'Unduh ZIP Semua Karyawan']);

        $url = route('karyawan.exportQrCodeZip');
        $selected = $this->readQrArchive($this->post($url, [
            'selected_nips' => json_encode([$second->nip, $first->nip, $second->nip]),
        ]));
        $all = $this->readQrArchive($this->post($url, ['all' => '1']));

        $firstFilename = 'QR-'.$first->slug_nama.'.png';
        $secondFilename = 'QR-'.$second->slug_nama.'.png';
        $thirdFilename = 'QR-'.$third->slug_nama.'.png';
        $this->assertSame([$secondFilename, $firstFilename], array_keys($selected));
        $this->assertSame([$firstFilename, $secondFilename, $thirdFilename], array_keys($all));

        foreach ([$firstFilename => $first, $secondFilename => $second, $thirdFilename => $third] as $filename => $employee) {
            $single = $this->get(route('karyawan.downloadQr', $employee->uuid))->assertOk()->getContent();
            $dimensions = getimagesizefromstring($all[$filename]);
            $this->assertSame([2048, 2048, 'image/png'], [$dimensions[0], $dimensions[1], $dimensions['mime']]);
            $this->assertSame(6, ord($all[$filename][25]));
            $this->assertSame($single, $all[$filename]);
            if (isset($selected[$filename])) {
                $this->assertSame($single, $selected[$filename]);
            }
        }
    }

    private function readQrArchive(TestResponse $download): array
    {
        $download->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
        $response = $download->baseResponse;
        $path = $response->getFile()->getPathname();
        $zip = new ZipArchive;
        try {
            $this->assertTrue($zip->open($path, ZipArchive::CHECKCONS));
            $entries = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                $image = $zip->getFromIndex($index);
                $this->assertIsString($name);
                $this->assertIsString($image);
                $this->assertArrayNotHasKey($name, $entries);
                $entries[$name] = $image;
            }
            $zip->close();

            $archive = file_get_contents($path);
            ob_start();
            try {
                $response->sendContent();
            } finally {
                $sent = ob_get_clean();
            }
            $this->assertSame($archive, $sent);
            $this->assertFileDoesNotExist($path);

            return $entries;
        } finally {
            unset($zip);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_authenticated_card_preview_requires_employee_detail_access_and_contains_photo_and_qr(): void
    {
        Storage::fake('public');
        $photo = UploadedFile::fake()->image('employee.png', 80, 60);
        $avatar = $photo->store('karyawan/avatar', 'public');
        $employee = Karyawan::create($this->employeeData($this->position(), $this->division('OPS'), [
            'nama_depan' => 'Rani', 'nama_belakang' => 'Putri', 'avatar' => $avatar,
        ]));
        $detailUrl = route('karyawan.idCardDetail', $employee->uuid);
        $downloadUrl = route('karyawan.downloadQr', $employee->uuid);
        $this->get($detailUrl)->assertRedirect(route('login'));
        $this->getJson($detailUrl)->assertUnauthorized()->assertDontSee('employee@example.test');
        $this->get($downloadUrl)->assertRedirect(route('login'));
        $this->getJson($downloadUrl)->assertUnauthorized();
        $this->postJson(route('karyawan.exportQrCodeZip'), ['all' => '1'])->assertUnauthorized();
        $this->getJson(route('karyawan.show', $employee->nip))->assertUnauthorized()->assertDontSee('employee@example.test');

        $user = $this->signIn('employee');
        $user->givePermissionTo('karyawan.view');
        $this->get(route('karyawan.index'))->assertOk()->assertDontSeeText(['Detail ID Card', 'Download QR']);
        $this->get($detailUrl)->assertNotFound()->assertDontSee('employee@example.test');
        $this->get($downloadUrl)->assertNotFound();
        $this->postJson(route('karyawan.exportQrCodeZip'), ['all' => '1'])->assertForbidden();
        $this->postJson(route('karyawan.exportQrCodeZip'), ['selected_nips' => json_encode([$employee->nip])])->assertForbidden();

        $user->givePermissionTo('karyawan.detail');
        $this->get(route('karyawan.index'))->assertOk()->assertSeeText(['Detail ID Card', 'Download QR'])
            ->assertSee([$detailUrl, $downloadUrl]);
        $qr = $this->get(route('karyawan.qrCode', $employee->uuid))->assertOk()->getContent();
        $preview = $this->get($detailUrl)->assertOk()->assertViewIs('karyawan.id-card-detail')
            ->assertSeeText(['Detail ID Card', 'Rani Putri', 'Download PDF', 'Download QR', 'Kembali ke Karyawan', 'Logout',
                'NIP 000123', 'employee@example.test', '08123456789'])
            ->assertSee($downloadUrl)
            ->assertSee('data-pdf-filename="000123-rani-putri.pdf"', false)
            ->assertSee('data:image/png;base64,'.base64_encode(Storage::disk('public')->get($avatar)), false)
            ->assertSee('data:image/png;base64,'.base64_encode($qr), false);
        $this->assertContains('no-store', explode(', ', $preview->headers->get('Cache-Control')));

        $this->get(route('karyawan.idCard', $employee->slug_nama))->assertOk()
            ->assertDontSee('data-card-qr', false)->assertDontSee('employee@example.test')
            ->assertDontSee('html2canvas')->assertDontSee(['Download PDF', 'Download QR']);
        $employee->update(['status' => false]);
        $this->get($detailUrl)->assertOk()->assertSeeText('Nonaktif');
        $this->get(route('karyawan.idCard', $employee->slug_nama))->assertNotFound();
    }

    public function test_qr_download_has_exact_pixels_for_the_high_correction_symbol_and_quiet_zone(): void
    {
        $this->signIn('admin');
        $employee = Karyawan::create($this->employeeData($this->position(), $this->division('OPS')));
        $downloadUrl = route('karyawan.downloadQr', $employee->uuid);

        foreach (['http://localhost:8000', 'https://employees.example.test'] as $origin) {
            config(['app.url' => $origin]);
            $response = $this->get($downloadUrl)->assertOk()
                ->assertHeader('Content-Type', 'image/png')
                ->assertHeader('Content-Disposition', 'attachment; filename=QR-employee.png');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertQrPixels($response->getContent(), $origin.'/id-card/employee');
        }
    }

    private function assertQrPixels(string $png, string $url): void
    {
        $this->assertSame(6, ord($png[25]));
        $image = imagecreatefromstring($png);
        $this->assertInstanceOf(\GdImage::class, $image);
        $size = 2048;
        $this->assertSame([$size, $size], [imagesx($image), imagesy($image)]);

        $matrix = (new MatrixFactory)->create(new QrCode(data: $url, errorCorrectionLevel: ErrorCorrectionLevel::High));
        $count = $matrix->getBlockCount();
        $modulePixels = intdiv($size, $count + 8);
        $start = intdiv($size - $count * $modulePixels, 2);
        $end = $start + $count * $modulePixels;
        $this->assertGreaterThanOrEqual(4 * $modulePixels, $start);
        $this->assertGreaterThanOrEqual(4 * $modulePixels, $size - $end);

        for ($y = 0; $y < $size; $y++) {
            $row = $y >= $start && $y < $end ? intdiv($y - $start, $modulePixels) : null;
            for ($x = 0; $x < $size; $x++) {
                $black = $row !== null && $x >= $start && $x < $end
                    && $matrix->getBlockValue($row, intdiv($x - $start, $modulePixels)) === 1;
                if (imagecolorat($image, $x, $y) !== ($black ? 0x000000 : 0x7fffffff)) {
                    $this->fail("Unexpected QR pixel at ({$x}, {$y}).");
                }
            }
        }
    }

    public function test_public_cards_distinguish_duplicate_slugs_and_never_render_private_fields(): void
    {
        $position = $this->position();
        $first = Karyawan::create($this->employeeData($position, $this->division('OPS'), [
            'nama_depan' => 'Alex', 'nama_belakang' => 'Putra', 'alamat' => 'Private Address',
            'tempat_lahir' => 'Private Birthplace', 'tgl_lahir' => '1990-12-05', 'jenis_kelamin' => 'laki-laki',
        ]));
        $second = Karyawan::create($this->employeeData($position, $this->division('FIN'), [
            'nama_depan' => 'Alex', 'nama_belakang' => 'Putra', 'nip' => '000124',
            'email' => 'other@example.test', 'no_hp' => '08123456790',
        ]));
        $this->assertSame('alex-putra', $first->slug_nama);
        $this->assertStringStartsWith('alex-putra--', $second->slug_nama);
        $firstCard = route('karyawan.idCard', $first->slug_nama);
        $secondCard = route('karyawan.idCard', $second->slug_nama);
        $this->get($firstCard)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSeeText(['Alex Putra', 'OPS Department', 'Staff', 'Aktif', 'Masuk dengan Keycloak'])
            ->assertSee(route('karyawan.idCardLogin', $first->slug_nama))
            ->assertViewHas('card', fn (array $card) => array_keys($card) === ['name', 'position', 'department', 'division', 'photo', 'active'])
            ->assertDontSee(['000123', 'employee@example.test', '08123456789', 'Private Address', 'Private Birthplace', '1990-12-05', $first->uuid,
                'Jenis Kelamin', 'Download PDF', 'data-pdf-filename', 'jspdf']);
        $this->get($secondCard)->assertOk()->assertSeeText('FIN Department')->assertDontSeeText('OPS Department');
        $this->get(route('karyawan.idCard', ['slug' => 'alex-putra', 'employee' => $second->uuid]))
            ->assertRedirect($second->idCardUrl());
        $this->get(route('karyawan.idCard', ['slug' => 'unrelated', 'employee' => $second->uuid]))->assertNotFound();
        $this->get(route('karyawan.qrCode', $first->uuid))->assertRedirect(route('login'));

        $this->signIn('admin');
        $this->get($firstCard)->assertOk()->assertDontSee(['Private Address', '08123456789', 'Download PDF']);
        $this->get(route('karyawan.idCardDetail', $first->uuid))->assertOk()
            ->assertSeeText(['Kembali ke Dashboard', 'Private Address', 'Private Birthplace', '5 Desember 1990', 'Laki Laki']);
    }

    private function division(string $departmentCode): Divisi
    {
        $department = Departemen::create(['kode_departemen' => $departmentCode, 'departemen' => $departmentCode.' Department']);

        return $department->divisis()->create(['kode_divisi' => 'FIELD', 'nama_divisi' => 'Field']);
    }

    private function position(string $code = 'STAFF'): Posisi
    {
        return Posisi::create(['kode_posisi' => $code, 'nama_posisi' => 'Staff']);
    }

    private function employeeData(Posisi $position, Divisi $division, array $overrides = []): array
    {
        return [
            'departemen_uuid' => $division->uuid_departemen, 'divisi_uuid' => $division->uuid,
            'uuid_posisi' => $position->uuid, 'nip' => '000123', 'nama_depan' => 'Employee',
            'email' => 'employee@example.test', 'no_hp' => '08123456789', 'status' => true,
            ...$overrides,
        ];
    }

    private function signIn(string $role): User
    {
        $issuer = 'https://sso.example.test/realms/company-dev';
        $user = $this->user('manager@example.test');
        $user->forceFill(['keycloak_issuer' => $issuer, 'keycloak_subject' => 'manager', 'keycloak_verified_at' => now()])->save();
        $user->assignRole($role);
        $user = $user->fresh();
        $this->actingAs($user)->withSession(['keycloak.identity' => [$issuer, 'manager']]);

        return $user;
    }

    private function user(string $email): User
    {
        return User::create(['slug' => 'sprint-user', 'nama_depan' => 'Sprint User', 'email' => $email, 'password' => 'test-password']);
    }
}

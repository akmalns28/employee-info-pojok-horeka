<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

final class SeededAccount
{
    public static function create(string $email, string $firstName, ?string $lastName, string $role, bool $defaultAdmin = false): void
    {
        DB::transaction(function () use ($email, $firstName, $lastName, $role, $defaultAdmin) {
            if (User::whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first()) {
                return;
            }

            $user = new User([
                'email' => $email,
                'nama_depan' => $firstName,
                'nama_belakang' => $lastName,
                'slug' => Str::slug(trim($firstName.' '.$lastName)),
                'password' => Str::random(64),
            ]);
            $user->forceFill([
                'keycloak_enrollment_email' => $email,
                'keycloak_bootstrap_admin' => $defaultAdmin,
            ])->save();
            $user->assignRole(Role::findByName($role, 'web'));
        }, attempts: 3);
    }
}

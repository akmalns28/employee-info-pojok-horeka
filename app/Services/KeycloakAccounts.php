<?php

namespace App\Services;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class KeycloakAccounts
{
    /** @param array{issuer: string, subject: string, email: string, first_name: string, last_name: ?string} $identity */
    public function synchronize(array $identity): User
    {
        return DB::transaction(function () use ($identity) {
            $user = User::where('keycloak_subject', $identity['subject'])->lockForUpdate()->first();

            if ($user && ($user->keycloak_issuer !== $identity['issuer'] || $user->keycloak_subject !== $identity['subject'])) {
                throw new AuthorizationException;
            }

            if ($user && $user->keycloak_verified_at === null && strtolower($user->email) !== $identity['email']) {
                throw new AuthorizationException;
            }

            $emailOwner = User::whereRaw('LOWER(email) = ?', [$identity['email']]);
            if ($user) {
                $emailOwner->whereKeyNot($user->getKey());
            }
            $owners = $emailOwner->limit(2)->lockForUpdate()->get();
            if ($owners->isNotEmpty()) {
                $candidate = $owners->first();
                if ($user || $owners->count() !== 1 || $candidate->keycloak_subject !== null
                    || $candidate->keycloak_issuer !== null || $candidate->keycloak_verified_at !== null
                    || $candidate->keycloak_enrollment_email !== $identity['email']
                ) {
                    throw new AuthorizationException;
                }
                $user = $candidate;
            }

            $user ??= new User(['password' => Str::random(64)]);
            $user->forceFill([
                'keycloak_issuer' => $identity['issuer'],
                'keycloak_subject' => $identity['subject'],
                'keycloak_verified_at' => $user->keycloak_verified_at ?? now(),
                'keycloak_enrollment_email' => null,
                'is_active' => $user->exists ? $user->is_active : true,
                'email' => $identity['email'],
                'nama_depan' => $identity['first_name'],
                'nama_belakang' => $identity['last_name'],
                'slug' => Str::slug(trim($identity['first_name'].' '.$identity['last_name'])),
            ]);

            if (! $user->is_active) {
                throw new AuthorizationException;
            }

            $isDefaultAdmin = $identity['email'] === config('app.default_admin_email');
            if (! $isDefaultAdmin && $user->keycloak_bootstrap_admin) {
                if ($user->hasRole('admin')) {
                    $user->removeRole('admin');
                }
                $user->keycloak_bootstrap_admin = false;
            }

            $user->save();
            $this->linkEmployee($user);

            if (! $user->hasActiveAccount()) {
                throw new AuthorizationException;
            }

            if ($isDefaultAdmin && ! $user->hasAnyRole(['admin', 'super admin'])) {
                $user->assignRole(Role::findOrCreate('admin', 'web'));
                $user->keycloak_bootstrap_admin = true;
                $user->save();
            }

            return $user;
        }, attempts: 3);
    }

    private function linkEmployee(User $user): void
    {
        $linked = $user->karyawan()->lockForUpdate()->first();
        $matches = Karyawan::whereRaw('LOWER(email) = ?', [$user->email])->limit(2)->lockForUpdate()->get();
        $employee = $matches->first();

        if ($matches->count() > 1 || ($employee && (
            ($linked && ! $linked->is($employee))
            || ($employee->user_uuid !== null && $employee->user_uuid !== $user->uuid)
            || ($employee->user_uuid === null && $employee->legacy_user_uuid !== null && $employee->legacy_user_uuid !== $user->uuid)
        ))) {
            throw new AuthorizationException;
        }

        if ($employee && $employee->user_uuid === null) {
            $employee->user()->associate($user);
            $employee->save();
        }

        $user->setRelation('karyawan', $linked ?? $employee);
    }
}

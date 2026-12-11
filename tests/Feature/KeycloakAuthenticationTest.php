<?php

namespace Tests\Feature;

use App\Models\Departemen;
use App\Models\Karyawan;
use App\Models\Posisi;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class KeycloakAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://sso.example.test/realms/company-dev';

    private const ENDPOINT = self::ISSUER.'/protocol/openid-connect/';

    private const REDIRECT_URI = 'https://employees.example.test/auth/keycloak/callback';

    private const ADMIN_EMAIL = 'admin@example.test';

    private static OpenSSLAsymmetricKey $privateKey;

    private string $idToken = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config([
            'app.url' => 'https://internal.example.test',
            'app.default_admin_email' => self::ADMIN_EMAIL,
            'services.keycloak' => [
                'base_url' => 'https://sso.example.test',
                'realm' => 'company-dev',
                'client_id' => 'employee-info',
                'client_secret' => 'test-client-secret',
                'redirect_uri' => self::REDIRECT_URI,
            ],
        ]);

        self::$privateKey ??= $this->generateSigningKey();
        $rsa = openssl_pkey_get_details(self::$privateKey)['rsa'];

        Http::preventStrayRequests();
        Http::fake([
            self::ENDPOINT.'token' => fn () => Http::response([
                'id_token' => $this->idToken,
                'access_token' => 'discarded-access-token',
                'refresh_token' => 'discarded-refresh-token',
            ]),
            self::ENDPOINT.'certs' => Http::response(['keys' => [[
                'kid' => 'signing-key',
                'kty' => 'RSA',
                'use' => 'sig',
                'alg' => 'RS256',
                'n' => JWT::urlsafeB64Encode($rsa['n']),
                'e' => JWT::urlsafeB64Encode($rsa['e']),
            ]]]),
        ]);
    }

    public function test_verified_default_admin_is_provisioned_and_logs_out_of_sso(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $query = $this->startSso();
        $initialSessionId = session()->getId();
        $verifier = session('keycloak.challenge.verifier');

        $this->assertSame('code', $query['response_type']);
        $this->assertSame(self::REDIRECT_URI, $query['redirect_uri']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame('openid email profile', $query['scope']);
        $this->assertArrayNotHasKey('prompt', $query);
        $this->assertSame(JWT::urlsafeB64Encode(hash('sha256', $verifier, true)), $query['code_challenge']);
        $this->assertArrayNotHasKey('client_secret', $query);

        $callback = $this->completeSso($query, ['email' => strtoupper(self::ADMIN_EMAIL)]);
        $callback->assertRedirect(route('dashboard'))->assertHeader('Referrer-Policy', 'no-referrer');
        $callback->assertSessionMissing('keycloak.challenge');
        $this->assertNotSame($initialSessionId, session()->getId());

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(self::ADMIN_EMAIL, $user->email);
        $this->assertSame('Alex', $user->nama_depan);
        $this->assertSame('Employee', $user->nama_belakang);
        $this->assertSame('subject-1', $user->keycloak_subject);
        $this->assertTrue($user->hasRole('admin'));
        $this->assertSame([self::ISSUER, 'subject-1'], session('keycloak.identity'));
        $this->assertSame($this->idToken, Crypt::decryptString(session('keycloak.logout_hint')));
        $this->assertStringNotContainsString($this->idToken, json_encode(session()->all()));
        $this->assertStringNotContainsString('discarded-access-token', json_encode(session()->all()));
        $this->assertStringNotContainsString('discarded-refresh-token', json_encode(session()->all()));
        $this->get(route('dashboard'))->assertOk()->assertSeeText('Pojok Horeka Employee Info');
        $this->get(route('user.index'))->assertOk();

        Http::assertSent(fn (Request $request) => $request->url() === self::ENDPOINT.'token'
            && $request['grant_type'] === 'authorization_code'
            && $request['client_secret'] === 'test-client-secret'
            && $request['code_verifier'] === $verifier
            && $request['redirect_uri'] === self::REDIRECT_URI);

        $sessionId = session()->getId();
        $csrfToken = session()->token();
        $logout = $this->post(route('logout'));
        $logout->assertRedirect(self::ENDPOINT.'logout?'.http_build_query([
            'client_id' => 'employee-info',
            'post_logout_redirect_uri' => 'https://employees.example.test/login',
            'id_token_hint' => $this->idToken,
        ], encoding_type: PHP_QUERY_RFC3986))->assertHeader('Referrer-Policy', 'no-referrer');
        $logout->assertSessionMissing('keycloak.identity')->assertSessionMissing('keycloak.logout_hint');
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame($csrfToken, session()->token());
        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get('/auth/google')->assertNotFound();
    }

    public function test_logout_supports_sessions_created_before_the_logout_hint_was_added(): void
    {
        $this->completeSso($this->startSso(), ['email' => self::ADMIN_EMAIL])->assertRedirect(route('home'));
        session()->forget('keycloak.logout_hint');
        config(['services.keycloak.post_logout_redirect_uri' => 'https://employee-info.pojokhoreka.com/login']);

        $this->post(route('logout'))
            ->assertRedirect(self::ENDPOINT.'logout?client_id=employee-info&post_logout_redirect_uri=https%3A%2F%2Femployee-info.pojokhoreka.com%2Flogin')
            ->assertSessionMissing('keycloak.identity');
        $this->assertGuest();
    }

    public function test_unapproved_accounts_cannot_sign_in_until_explicitly_authorized(): void
    {
        $this->seed(PermissionSeeder::class);

        $initial = $this->startSso();
        $initialCsrfToken = session()->token();
        $retry = $this->assertSsoRetry($this->completeSso($initial, ['realm_access' => ['roles' => ['admin']]]));

        foreach (['state', 'nonce', 'code_challenge'] as $key) {
            $this->assertNotSame($initial[$key], $retry[$key]);
        }
        $this->assertNotSame($initialCsrfToken, session()->token());
        $this->assertGuest();
        $user = User::sole();
        $this->assertFalse($user->hasApplicationAccess());

        $user->givePermissionTo(['dashboard.view', 'user.view']);
        $this->completeSso($retry, ['given_name' => 'Updated', 'email' => 'updated@example.test'])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame('updated@example.test', $user->fresh()->email);
        $this->assertSame('Updated', $user->fresh()->nama_depan);
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('user.index'))->assertForbidden();
        $this->get(route('karyawan.index'))->assertForbidden();

        $user->syncPermissions([]);
        Auth::forgetGuards();
        $this->get(route('dashboard'))->assertForbidden();
        $this->assertGuest();
    }

    public function test_legacy_account_requires_explicit_link_and_a_matching_email_on_first_login(): void
    {
        $existing = User::create([
            'slug' => 'legacy-admin',
            'nama_depan' => 'Legacy Admin',
            'email' => strtoupper(self::ADMIN_EMAIL),
            'google_id' => 'legacy-identity',
            'password' => 'test-password',
        ]);

        $this->assertSsoRetry($this->completeSso($this->startSso(), ['email' => self::ADMIN_EMAIL]));
        $this->assertGuest();
        $this->assertNull($existing->fresh()->keycloak_subject);

        $this->artisan('keycloak:link', ['user' => $existing->uuid, 'subject' => 'subject-1'])->assertSuccessful();
        $this->assertSsoRetry($this->completeSso($this->startSso()));
        $this->assertGuest();
        $this->assertNull($existing->fresh()->keycloak_verified_at);

        $this->completeSso($this->startSso(), ['email' => self::ADMIN_EMAIL])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($existing);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame('legacy-identity', $existing->fresh()->google_id);

        $this->post(route('logout'));
        $this->assertSsoRetry($this->completeSso($this->startSso(), ['email' => self::ADMIN_EMAIL, 'sub' => 'different-subject']));
        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_inactive_users_cannot_sign_in_and_deactivation_invalidates_existing_access(): void
    {
        $this->completeSso($this->startSso(), ['email' => self::ADMIN_EMAIL])->assertRedirect(route('home'));
        $user = User::sole();
        $user->forceFill(['is_active' => false])->save();

        Auth::forgetGuards();
        $this->get(route('user.index'))->assertForbidden();
        $this->assertGuest();

        $this->assertSsoRetry($this->completeSso($this->startSso(), ['email' => self::ADMIN_EMAIL]));
        $this->assertGuest();
    }

    public function test_default_admin_grant_is_revoked_when_the_configured_email_changes(): void
    {
        $this->completeSso($this->startSso(), ['email' => self::ADMIN_EMAIL])->assertRedirect(route('home'));
        $user = User::sole();

        config(['app.default_admin_email' => 'another-admin@example.test']);
        Auth::forgetGuards();
        $this->get(route('user.index'))->assertForbidden();
        $this->assertGuest();

        $this->assertSsoRetry($this->completeSso($this->startSso(), ['email' => self::ADMIN_EMAIL]));
        $this->assertGuest();
        $this->assertFalse($user->fresh()->hasRole('admin'));
    }

    public function test_employee_is_sent_to_their_linked_card_while_public_cards_remain_accessible(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $this->assertSsoRetry($this->completeSso($this->startSso()));
        $user = User::sole();
        $user->assignRole('employee');
        $user->givePermissionTo('karyawan.view');

        $position = $this->employeePosition();
        $ownEmployee = $this->employee($position, [
            'nip' => '0001', 'nama_depan' => 'Own Card', 'email' => $user->email, 'alamat' => 'Own Private Address',
        ]);
        $otherEmployee = $this->employee($position, [
            'nip' => '0002', 'nama_depan' => 'Other Card', 'email' => 'other@example.test', 'alamat' => 'Other Private Address',
        ]);
        $link = ['user' => $user->uuid, 'subject' => $user->keycloak_subject];

        $this->artisan('keycloak:link', [...$link, '--employee' => $otherEmployee->uuid])->assertFailed();
        $this->artisan('keycloak:link', [...$link, '--employee' => $ownEmployee->uuid])->assertSuccessful();
        $this->assertNull($otherEmployee->fresh()->user_uuid);

        $detail = route('karyawan.idCardDetail', $ownEmployee->uuid);
        $this->get(route('karyawan.idCardLogin', $ownEmployee->slug_nama))->assertRedirect(route('keycloak.redirect'));
        $this->completeSso($this->startSso())->assertRedirect($detail);
        $this->get(route('home'))->assertRedirect($detail);
        $ownDownload = route('karyawan.downloadQr', $ownEmployee->uuid);
        $otherDownload = route('karyawan.downloadQr', $otherEmployee->uuid);
        $this->get($detail)->assertOk()->assertSeeText(['Own Private Address', 'Download PDF', 'Download QR', 'Logout'])
            ->assertSee($ownDownload);
        $this->get($ownDownload)->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=QR-own-card.png');
        $this->get($otherDownload)->assertNotFound();
        $this->get(route('karyawan.index'))->assertOk()->assertSee($ownDownload)->assertDontSee($otherDownload);
        $this->get(route('karyawan.idCardDetail', $otherEmployee->uuid))->assertNotFound()
            ->assertDontSee('Other Private Address');
        $this->get(route('karyawan.idCard', 'own-card'))->assertOk()->assertDontSee('Own Private Address');
        $this->get(route('karyawan.idCard', 'other-card'))->assertOk()->assertDontSee('Other Private Address');
        $this->getJson(route('karyawan.show', $otherEmployee->nip))->assertForbidden();
    }

    public function test_inactive_employee_email_cannot_bootstrap_an_administrator(): void
    {
        $this->employee($this->employeePosition(), [
            'nip' => '0001',
            'nama_depan' => 'Inactive', 'email' => self::ADMIN_EMAIL, 'status' => false,
        ]);

        $this->assertSsoRetry($this->completeSso($this->startSso(), ['email' => self::ADMIN_EMAIL]));
        $this->assertGuest();
        $this->assertDatabaseEmpty('users');
    }

    public function test_google_or_local_sessions_cannot_access_administration(): void
    {
        $user = User::create(['slug' => 'legacy', 'nama_depan' => 'Legacy', 'email' => self::ADMIN_EMAIL, 'password' => 'test-password']);
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $user->assignRole('admin');

        $this->actingAs($user)->get(route('user.index'))->assertForbidden();
        $this->assertGuest();
        $this->get(route('karyawan.idCard', 'another-employee'))->assertNotFound();
    }

    public function test_state_is_checked_before_token_exchange_and_consumed(): void
    {
        $query = $this->startSso();
        $this->completeSso($query, state: 'wrong-state')->assertRedirect(route('login'));
        $this->completeSso($query)->assertRedirect(route('login'));

        Http::assertNothingSent();
        $this->assertGuest();
        $this->assertDatabaseEmpty('users');
    }

    public function test_keycloak_error_restarts_sign_in_without_exchanging_a_code(): void
    {
        $query = $this->startSso();
        $retry = $this->assertSsoRetry($this->get(route('keycloak.callback', [
            'state' => $query['state'],
            'error' => 'access_denied',
        ])));
        $this->assertNotSame($query['state'], $retry['state']);

        $this->get(route('keycloak.callback', ['state' => $retry['state'], 'error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionMissing('keycloak.challenge');

        Http::assertNothingSent();
    }

    #[DataProvider('invalidClaims')]
    public function test_invalid_tokens_cannot_provision_an_admin(array $claims, bool $tamperSignature = false): void
    {
        $claims = ['email' => self::ADMIN_EMAIL, ...$claims];
        $retry = $this->assertSsoRetry($this->completeSso($this->startSso(), $claims, tamperSignature: $tamperSignature));
        $this->completeSso($retry, $claims, tamperSignature: $tamperSignature)
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Login SSO gagal diverifikasi.')
            ->assertSessionMissing('keycloak.challenge');

        $this->assertGuest();
        $this->assertDatabaseEmpty('users');
    }

    public static function invalidClaims(): array
    {
        return [
            'issuer' => [['iss' => 'https://another.example.test']],
            'audience' => [['aud' => 'another-client']],
            'untrusted extra audience' => [['aud' => ['employee-info', 'another-client'], 'azp' => 'employee-info']],
            'authorized party' => [['azp' => 'another-client']],
            'expiration' => [['exp' => 1]],
            'missing expiration' => [['exp' => null]],
            'nonce' => [['nonce' => 'wrong-nonce']],
            'unverified email' => [['email_verified' => false]],
            'invalid signature' => [[], true],
        ];
    }

    private function startSso(): array
    {
        return $this->authorizationQuery($this->get(route('keycloak.redirect')));
    }

    private function assertSsoRetry(TestResponse $response): array
    {
        $response->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        $query = $this->authorizationQuery($response);
        $this->assertSame('login', $query['prompt']);

        return $query;
    }

    private function authorizationQuery(TestResponse $response): array
    {
        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(self::ENDPOINT.'auth?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        return $query;
    }

    private function employeePosition(): Posisi
    {
        return Posisi::create(['kode_posisi' => 'STAFF', 'nama_posisi' => 'Staff']);
    }

    private function employee(Posisi $position, array $attributes): Karyawan
    {
        $department = Departemen::firstOrCreate(['kode_departemen' => 'OPS'], ['departemen' => 'Operations']);
        $division = $department->divisis()->firstOrCreate(['kode_divisi' => 'FIELD'], ['nama_divisi' => 'Field']);

        return Karyawan::create(['uuid_posisi' => $position->uuid, 'divisi_uuid' => $division->uuid, ...$attributes]);
    }

    private function generateSigningKey(): OpenSSLAsymmetricKey
    {
        $config = tempnam(sys_get_temp_dir(), 'keycloak-test-');

        try {
            $key = openssl_pkey_new([
                'config' => $config,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
                'private_key_bits' => 2048,
            ]);
            $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $key);

            return $key;
        } finally {
            unlink($config);
        }
    }

    private function completeSso(array $query, array $claims = [], ?string $state = null, bool $tamperSignature = false): TestResponse
    {
        $this->idToken = JWT::encode([
            'iss' => self::ISSUER,
            'aud' => 'employee-info',
            'iat' => time() - 5,
            'exp' => time() + 60,
            'nonce' => $query['nonce'],
            'sub' => 'subject-1',
            'email' => 'employee@example.test',
            'email_verified' => true,
            'given_name' => 'Alex',
            'family_name' => 'Employee',
            ...$claims,
        ], self::$privateKey, 'RS256', 'signing-key');

        if ($tamperSignature) {
            $signatureStart = strrpos($this->idToken, '.') + 1;
            $this->idToken[$signatureStart] = $this->idToken[$signatureStart] === 'A' ? 'B' : 'A';
        }

        return $this->get(route('keycloak.callback', ['state' => $state ?? $query['state'], 'code' => 'test-code', 'iss' => self::ISSUER]));
    }
}

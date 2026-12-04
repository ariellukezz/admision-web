<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DnidVerificacionTest extends TestCase
{
    private const PROVIDER_STATE = 'provider_state_abcdefghijklmnopqrstuvwxyz0123456789';

    private const PROVIDER_COOKIE = 'provider-state-cookie';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            VerifyCsrfToken::class,
            HandleInertiaRequests::class,
            ThrottleRequests::class,
        ]);

        config([
            'cache.default' => 'array',
            'app.url' => 'http://admision.test',
            'dnid.auth_url' => 'https://dnid.test/service_dnid',
            'dnid.client_id' => 'admision',
            'dnid.callback_url' => 'http://admision.test/auth/dnid/callback',
            'dnid.timeout' => 5,
        ]);
    }

    public function test_public_verification_renders_qr_without_authenticating(): void
    {
        [$state, $verifier, $pending] = $this->startVerification();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{48}$/', $state);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{64}$/', $verifier);
        $this->assertSame('publico', $pending['area']);
        $this->assertSame(self::PROVIDER_STATE, $pending['provider_state']);
        $this->assertSame(self::PROVIDER_COOKIE, $pending['provider_cookie']);
        $this->assertGuest();
        $this->assertTrue(session()->missing('auth_method'));

        Http::assertSent(fn ($request) => strtok($request->url(), '?') === 'https://dnid.test/service_dnid/login/dnid'
            && $request['client_id'] === 'admision'
            && $request['redirect_uri'] === 'http://admision.test/auth/dnid/callback'
            && $request['state'] === $state
            && $request['code_challenge'] === rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='));
    }

    public function test_invalid_qr_response_renders_an_error_without_saving_the_attempt(): void
    {
        Http::fake([
            'https://dnid.test/service_dnid/login/dnid*' => Http::response(null, 303, [
                'Location' => 'https://dnid.test/service_dnid/login/dnid?state='.self::PROVIDER_STATE,
                'Set-Cookie' => 'dnid_login_state='.self::PROVIDER_COOKIE.'; Path=/; HttpOnly; SameSite=Lax',
            ]),
            'https://dnid.test/service_dnid/auth/dnid/request*' => Http::response('invalid json'),
        ]);

        $this->get('/verificar-dni')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('VerificacionDni/Publica')
                ->where('area', 'publico')
                ->where('qrPngDataUrl', null)
                ->where('initialError', 'El servicio DNId devolvió un código QR inválido.'));

        $this->assertTrue(session()->missing('dnid.verificacion'));
        $this->assertGuest();
    }

    public function test_pending_status_does_not_exchange_the_authorization_code(): void
    {
        $this->startVerification();
        Http::fake([
            'https://dnid.test/service_dnid/auth/dnid/status*' => Http::response(['status' => 'PENDING']),
        ]);

        $this->postJson('/verificar-dni/estado')
            ->assertOk()
            ->assertExactJson(['status' => 'PENDING']);

        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/oauth/token'));
        $this->assertGuest();
    }

    public function test_expired_status_clears_the_verification_session(): void
    {
        $this->startVerification();
        Http::fake([
            'https://dnid.test/service_dnid/auth/dnid/status*' => Http::response(['status' => 'EXPIRED']),
        ]);

        $this->postJson('/verificar-dni/estado')
            ->assertOk()
            ->assertJsonPath('status', 'EXPIRED')
            ->assertSessionMissing('dnid.verificacion');

        $this->postJson('/verificar-dni/estado')
            ->assertGone()
            ->assertJsonPath('status', 'FAILED');
    }

    public function test_completed_status_returns_shared_identity_without_login_or_user_creation(): void
    {
        [$state, $verifier] = $this->startVerification();
        $this->fakeSubmittedIdentity($state);

        $this->postJson('/verificar-dni/estado')
            ->assertOk()
            ->assertJsonPath('status', 'COMPLETED')
            ->assertJsonPath('identity.dni', '47291038')
            ->assertJsonPath('identity.nombres', 'JUAN CARLOS')
            ->assertJsonPath('identity.apellidos', 'PEREZ LOPEZ')
            ->assertJsonPath('identity.nombre_completo', 'JUAN CARLOS PEREZ LOPEZ')
            ->assertSessionMissing('dnid.verificacion');

        $this->assertGuest();
        $this->assertTrue(session()->missing('auth_method'));
        Http::assertSent(fn ($request) => $request->url() === 'https://dnid.test/service_dnid/oauth/token'
            && $request['grant_type'] === 'authorization_code'
            && $request['redirect_uri'] === 'http://admision.test/auth/dnid/callback'
            && $request['code_verifier'] === $verifier);
    }

    public function test_unverified_identity_is_rejected(): void
    {
        [$state] = $this->startVerification();
        $this->fakeSubmittedIdentity($state, ['verified' => false, 'identity' => ['dni' => '47291038']]);

        $this->postJson('/verificar-dni/estado')
            ->assertStatus(400)
            ->assertJsonPath('status', 'FAILED')
            ->assertJsonPath('message', 'El servicio DNId no confirmó una identidad verificada.')
            ->assertSessionMissing('dnid.verificacion');

        $this->assertGuest();
    }

    public function test_foreign_provider_callback_is_rejected_before_code_exchange(): void
    {
        [$state] = $this->startVerification();
        Http::fake([
            'https://dnid.test/service_dnid/auth/dnid/status*' => Http::response(['status' => 'SUBMITTED']),
            'https://dnid.test/service_dnid/auth/dnid/callback*' => Http::response(null, 303, [
                'Location' => 'https://attacker.example/auth/dnid/callback?'.http_build_query([
                    'state' => $state,
                    'code' => str_repeat('a', 32),
                ]),
            ]),
        ]);

        $this->postJson('/verificar-dni/estado')
            ->assertStatus(400)
            ->assertJsonPath('status', 'FAILED')
            ->assertSessionMissing('dnid.verificacion');

        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/oauth/token'));
        $this->assertGuest();
    }

    public function test_admin_verification_requires_an_administrator(): void
    {
        $this->get('/admin/verificar-dni')->assertRedirect('/login');

        $this->actingAs($this->user(8));
        $this->get('/admin/verificar-dni')->assertForbidden();
    }

    public function test_administrator_can_start_and_complete_a_standalone_verification(): void
    {
        $admin = $this->user(1);
        $this->actingAs($admin);
        [$state] = $this->startVerification('/admin/verificar-dni', 'Admin/VerificarDni', 'admin');
        $this->fakeSubmittedIdentity($state);

        $this->postJson('/admin/verificar-dni/estado')
            ->assertOk()
            ->assertJsonPath('status', 'COMPLETED')
            ->assertJsonPath('identity.dni', '47291038')
            ->assertSessionMissing('dnid.verificacion');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_admin_status_cannot_consume_a_public_verification(): void
    {
        $this->startVerification();
        $this->actingAs($this->user(1));

        $this->postJson('/admin/verificar-dni/estado')
            ->assertGone()
            ->assertJsonPath('status', 'FAILED')
            ->assertSessionMissing('dnid.verificacion');
    }

    private function startVerification(
        string $url = '/verificar-dni',
        string $component = 'VerificacionDni/Publica',
        string $area = 'publico',
    ): array {
        Http::fake([
            'https://dnid.test/service_dnid/login/dnid*' => Http::response(null, 303, [
                'Location' => 'https://dnid.test/service_dnid/login/dnid?state='.self::PROVIDER_STATE,
                'Set-Cookie' => 'dnid_login_state='.self::PROVIDER_COOKIE.'; Path=/; HttpOnly; SameSite=Lax',
            ]),
            'https://dnid.test/service_dnid/auth/dnid/request*' => Http::response([
                'qr_png_data_url' => 'data:image/png;base64,'.base64_encode('png'),
                'deep_link' => 'openid4vp://request_uri=example',
                'expires_at_epoch_ms' => (int) ((microtime(true) + 60) * 1000),
            ]),
        ]);

        $this->get($url)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component($component)
                ->where('area', $area)
                ->where('qrPngDataUrl', 'data:image/png;base64,'.base64_encode('png'))
                ->where('deepLink', 'openid4vp://request_uri=example')
                ->where('initialError', ''));

        $pending = session('dnid.verificacion');
        $this->assertIsArray($pending);
        $this->assertSame($area, $pending['area']);

        return [$pending['state'], $pending['verifier'], $pending];
    }

    private function fakeSubmittedIdentity(string $state, ?array $tokenResponse = null): void
    {
        Http::fake([
            'https://dnid.test/service_dnid/auth/dnid/status*' => Http::response(['status' => 'SUBMITTED']),
            'https://dnid.test/service_dnid/auth/dnid/callback*' => Http::response(null, 303, [
                'Location' => 'http://admision.test/auth/dnid/callback?'.http_build_query([
                    'state' => $state,
                    'code' => str_repeat('a', 32),
                ]),
            ]),
            'https://dnid.test/service_dnid/oauth/token' => Http::response($tokenResponse ?? [
                'verified' => true,
                'identity' => [
                    'dni' => '47291038',
                    'full_name' => 'JUAN CARLOS PEREZ LOPEZ',
                    'given_names' => 'JUAN CARLOS',
                    'family_names' => 'PEREZ LOPEZ',
                ],
            ]),
        ]);
    }

    private function user(int $role): User
    {
        $user = new User();
        $user->id = 1;
        $user->id_rol = $role;
        $user->estado = 1;
        $user->name = 'Usuario de prueba';

        return $user;
    }
}

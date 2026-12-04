<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DnidSsoLoginTest extends TestCase
{
    private const PROVIDER_STATE = 'provider_state_abcdefghijklmnopqrstuvwxyz0123456789';

    private const PROVIDER_COOKIE = 'provider-state-cookie';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifyCsrfToken::class);

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'app.url' => 'http://admision.test',
        ]);

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('dni')->unique();
            $table->string('name');
            $table->string('email')->nullable()->unique();
            $table->string('password');
            $table->unsignedBigInteger('id_rol')->default(8);
            $table->boolean('estado')->default(true);
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->string('action');
            $table->string('model');
            $table->string('tabla');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('direccion')->nullable();
            $table->timestamp('fecha')->nullable();
        });
    }

    public function test_login_renders_the_qr_in_the_application_and_stores_pkce_state(): void
    {
        [$query, $verifier, $pending] = $this->startDnidLogin();

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{48}$/', $query['state']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{64}$/', $verifier);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $query['code_challenge']);
        $this->assertSame(self::PROVIDER_STATE, $pending['provider_state']);
        $this->assertSame(self::PROVIDER_COOKIE, $pending['provider_cookie']);
        $this->assertArrayNotHasKey('response_type', $query);

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => strtok($request->url(), '?') === 'https://dnid.test/service_dnid/login/dnid'
            && $request['client_id'] === 'admision'
            && $request['redirect_uri'] === 'http://admision.test/auth/dnid/callback'
            && $request['state'] === $query['state']
            && $request['code_challenge'] === $query['code_challenge']);
        Http::assertSent(fn ($request) => strtok($request->url(), '?') === 'https://dnid.test/service_dnid/auth/dnid/request'
            && $request['state'] === self::PROVIDER_STATE
            && $request->hasHeader('Cookie', 'dnid_login_state='.self::PROVIDER_COOKIE));
    }

    public function test_invalid_qr_response_returns_the_user_to_login(): void
    {
        config([
            'dnid.auth_url' => 'https://dnid.test/service_dnid',
            'dnid.callback_url' => 'http://admision.test/auth/dnid/callback',
        ]);

        Http::fake([
            'https://dnid.test/service_dnid/login/dnid*' => Http::response(null, 303, [
                'Location' => 'https://dnid.test/service_dnid/login/dnid?state='.self::PROVIDER_STATE,
                'Set-Cookie' => 'dnid_login_state='.self::PROVIDER_COOKIE.'; Path=/; HttpOnly; SameSite=Lax',
            ]),
            'https://dnid.test/service_dnid/auth/dnid/request*' => Http::response('invalid json', 200),
        ]);

        $this->get('/auth/dnid')
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'El servicio DNId devolvió un código QR inválido.')
            ->assertSessionMissing('dnid.oauth');
    }

    public function test_status_returns_pending_without_calling_the_provider_callback(): void
    {
        $this->startDnidLogin();
        Http::fake([
            'https://dnid.test/service_dnid/auth/dnid/status*' => Http::response(['status' => 'PENDING']),
        ]);

        $this->postJson('/auth/dnid/status')->assertOk()->assertExactJson(['status' => 'PENDING']);

        Http::assertSentCount(1);
        Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/auth/dnid/callback'));
    }

    public function test_expired_status_clears_the_attempt_so_the_frontend_can_renew_it(): void
    {
        $this->startDnidLogin();
        Http::fake([
            'https://dnid.test/service_dnid/auth/dnid/status*' => Http::response(['status' => 'EXPIRED']),
        ]);

        $this->postJson('/auth/dnid/status')
            ->assertOk()
            ->assertJsonPath('status', 'EXPIRED')
            ->assertSessionMissing('dnid.oauth');

        $this->postJson('/auth/dnid/status')
            ->assertGone()
            ->assertJsonPath('status', 'FAILED');
    }

    public function test_submitted_status_returns_a_local_callback_and_completes_login(): void
    {
        $user = User::create($this->existingUserData());
        [$query, $verifier] = $this->startDnidLogin();
        $this->fakeSubmittedProviderCallback($query['state']);

        $this->postJson('/auth/dnid/status')
            ->assertOk()
            ->assertJsonPath('status', 'SUBMITTED')
            ->assertJsonPath('callback_url', '/auth/dnid/callback?'.http_build_query([
                'state' => $query['state'],
                'code' => str_repeat('a', 32),
            ]));

        $this->postJson('/auth/dnid/status')
            ->assertOk()
            ->assertJsonPath('callback_url', '/auth/dnid/callback?'.http_build_query([
                'state' => $query['state'],
                'code' => str_repeat('a', 32),
            ]));

        Http::fake([
            'https://dnid.test/service_dnid/oauth/token' => Http::response($this->verifiedIdentity()),
        ]);

        $this->get('/auth/dnid/callback?'.http_build_query([
            'code' => str_repeat('a', 32),
            'state' => $query['state'],
        ]))
            ->assertRedirect('/postulante/dashboard?seleccionar_proceso=1')
            ->assertSessionHas('auth_method', 'dnid');

        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn ($request) => $request->url() === 'https://dnid.test/service_dnid/oauth/token'
            && $request->hasHeader('Content-Type', 'application/json')
            && $request['client_id'] === 'admision'
            && $request['redirect_uri'] === 'http://admision.test/auth/dnid/callback'
            && $request['code_verifier'] === $verifier);
    }

    public function test_status_rejects_a_foreign_provider_callback_destination(): void
    {
        [$query] = $this->startDnidLogin();
        Http::fake([
            'https://dnid.test/service_dnid/auth/dnid/status*' => Http::response(['status' => 'SUBMITTED']),
            'https://dnid.test/service_dnid/auth/dnid/callback*' => Http::response(null, 303, [
                'Location' => 'https://attacker.example/auth/dnid/callback?'.http_build_query([
                    'state' => $query['state'],
                    'code' => str_repeat('a', 32),
                ]),
            ]),
        ]);

        $this->postJson('/auth/dnid/status')
            ->assertStatus(400)
            ->assertJsonPath('status', 'FAILED')
            ->assertSessionMissing('dnid.oauth');
    }

    public function test_status_rejects_a_provider_callback_with_a_mismatched_state(): void
    {
        [$query] = $this->startDnidLogin();
        Http::fake([
            'https://dnid.test/service_dnid/auth/dnid/status*' => Http::response(['status' => 'SUBMITTED']),
            'https://dnid.test/service_dnid/auth/dnid/callback*' => Http::response(null, 303, [
                'Location' => 'http://admision.test/auth/dnid/callback?'.http_build_query([
                    'state' => str_repeat('b', 48),
                    'code' => str_repeat('a', 32),
                ]),
            ]),
        ]);

        $this->postJson('/auth/dnid/status')
            ->assertStatus(400)
            ->assertSessionMissing('dnid.oauth');
    }

    public function test_callback_rejects_an_invalid_authorization_code(): void
    {
        [$query, $verifier] = $this->startDnidLogin();
        Http::fake([
            'https://dnid.test/service_dnid/oauth/token' => Http::response([
                'detail' => 'invalid authorization code',
            ], 400),
        ]);

        $this->get('/auth/dnid/callback?'.http_build_query([
            'code' => str_repeat('a', 32),
            'state' => $query['state'],
        ]))
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'No se pudo validar el acceso DNId. Inténtelo nuevamente.');

        $this->assertGuest();
        Http::assertSent(fn ($request) => $request->url() === 'https://dnid.test/service_dnid/oauth/token'
            && $request['code_verifier'] === $verifier);
    }

    public function test_callback_rejects_an_invalid_state_without_exchanging_the_code(): void
    {
        $this->startDnidLogin();
        Http::fake();

        $this->get('/auth/dnid/callback?'.http_build_query([
            'code' => str_repeat('a', 32),
            'state' => str_repeat('b', 48),
        ]))
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'La respuesta de DNId no es válida.');

        Http::assertNothingSent();
        $this->assertGuest();
    }

    public function test_callback_creates_an_active_postulante_for_a_new_identity(): void
    {
        [$query] = $this->startDnidLogin();
        Http::fake([
            'https://dnid.test/service_dnid/oauth/token' => Http::response($this->verifiedIdentity()),
        ]);

        $this->get('/auth/dnid/callback?'.http_build_query([
            'code' => str_repeat('a', 32),
            'state' => $query['state'],
        ]))
            ->assertRedirect('/postulante/dashboard?seleccionar_proceso=1')
            ->assertSessionHas('auth_method', 'dnid');

        $user = User::where('dni', '47291038')->firstOrFail();
        $this->assertSame('JUAN CARLOS PEREZ LOPEZ', $user->name);
        $this->assertNull($user->email);
        $this->assertSame(8, $user->id_rol);
        $this->assertSame(1, (int) $user->estado);
        $this->assertAuthenticatedAs($user);
    }

    public function test_callback_rejects_an_unverified_identity(): void
    {
        [$query] = $this->startDnidLogin();
        Http::fake([
            'https://dnid.test/service_dnid/oauth/token' => Http::response([
                'verified' => false,
                'identity' => ['dni' => '47291038'],
            ]),
        ]);

        $this->get('/auth/dnid/callback?'.http_build_query([
            'code' => str_repeat('a', 32),
            'state' => $query['state'],
        ]))
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'El servicio DNId devolvió una respuesta inválida.');

        $this->assertGuest();
    }

    public function test_callback_rejects_an_inactive_user(): void
    {
        User::create(array_merge($this->existingUserData(), ['estado' => false]));
        [$query] = $this->startDnidLogin();
        Http::fake([
            'https://dnid.test/service_dnid/oauth/token' => Http::response($this->verifiedIdentity()),
        ]);

        $this->get('/auth/dnid/callback?'.http_build_query([
            'code' => str_repeat('a', 32),
            'state' => $query['state'],
        ]))
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Su cuenta no está activa. Comuníquese con el administrador.');

        $this->assertGuest();
    }

    public function test_callback_rejects_an_unknown_dni_when_registration_is_disabled(): void
    {
        [$query] = $this->startDnidLogin();
        config(['dniauth.solo_usuarios_existentes' => true]);
        Http::fake([
            'https://dnid.test/service_dnid/oauth/token' => Http::response($this->verifiedIdentity()),
        ]);

        $this->get('/auth/dnid/callback?'.http_build_query([
            'code' => str_repeat('a', 32),
            'state' => $query['state'],
        ]))
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Su DNI no está registrado en este sitio. Comuníquese con el administrador.');

        $this->assertDatabaseMissing('users', ['dni' => '47291038']);
        $this->assertGuest();
    }

    private function startDnidLogin(): array
    {
        config([
            'dnid.auth_url' => 'https://dnid.test/service_dnid',
            'dnid.client_id' => 'admision',
            'dnid.callback_url' => 'http://admision.test/auth/dnid/callback',
            'dniauth.solo_usuarios_existentes' => false,
        ]);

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

        $expiresAt = (int) ((microtime(true) + 60) * 1000);
        $this->get('/auth/dnid')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Dnid')
                ->where('qrPngDataUrl', 'data:image/png;base64,'.base64_encode('png'))
                ->where('deepLink', 'openid4vp://request_uri=example')
                ->where('expiresAtEpochMs', fn ($value) => is_int($value) && $value > 0 && $value <= $expiresAt + 1000));

        $pending = session('dnid.oauth');
        $this->assertIsArray($pending);

        return [[
            'state' => $pending['state'],
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $pending['verifier'], true)), '+/', '-_'), '='),
        ], $pending['verifier'], $pending];
    }

    private function fakeSubmittedProviderCallback(string $state): void
    {
        Http::fake([
            'https://dnid.test/service_dnid/auth/dnid/status*' => Http::response(['status' => 'SUBMITTED']),
            'https://dnid.test/service_dnid/auth/dnid/callback*' => Http::response(null, 303, [
                'Location' => 'http://admision.test/auth/dnid/callback?'.http_build_query([
                    'state' => $state,
                    'code' => str_repeat('a', 32),
                ]),
            ]),
        ]);
    }

    private function existingUserData(): array
    {
        return [
            'dni' => '47291038',
            'name' => 'JUAN CARLOS PEREZ LOPEZ',
            'email' => 'juan@example.com',
            'password' => 'unused',
            'id_rol' => 8,
            'estado' => 1,
        ];
    }

    private function verifiedIdentity(): array
    {
        return [
            'verified' => true,
            'identity' => [
                'dni' => '47291038',
                'full_name' => 'JUAN CARLOS PEREZ LOPEZ',
                'given_names' => 'JUAN CARLOS',
                'family_names' => 'PEREZ LOPEZ',
            ],
        ];
    }
}

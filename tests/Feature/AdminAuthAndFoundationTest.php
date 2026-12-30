<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;
use RuntimeException;
use Tests\TestCase;

class AdminAuthAndFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function configureSecurityTestLog(): void
    {
        config([
            'logging.channels.security' => [
                'driver' => 'monolog',
                'handler' => TestHandler::class,
                'level' => 'info',
            ],
        ]);
    }

    private function securityLogHandler(): TestHandler
    {
        $handler = Log::channel('security')->getLogger()->getHandlers()[0] ?? null;
        $this->assertInstanceOf(TestHandler::class, $handler);

        return $handler;
    }

    /**
     * @param  array<string, string>  $vars
     */
    private function withEnvVars(array $vars, callable $callback): void
    {
        $backup = [];

        foreach ($vars as $key => $value) {
            $backup[$key] = [
                'env_exists' => array_key_exists($key, $_ENV),
                'env_value' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server_value' => $_SERVER[$key] ?? null,
                'getenv_value' => getenv($key),
            ];

            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv("{$key}={$value}");
        }

        try {
            $callback();
        } finally {
            foreach ($backup as $key => $state) {
                if ($state['env_exists']) {
                    $_ENV[$key] = $state['env_value'];
                } else {
                    unset($_ENV[$key]);
                }

                if ($state['server_exists']) {
                    $_SERVER[$key] = $state['server_value'];
                } else {
                    unset($_SERVER[$key]);
                }

                if ($state['getenv_value'] === false) {
                    putenv($key);
                } else {
                    putenv("{$key}={$state['getenv_value']}");
                }
            }
        }
    }

    public function test_guest_is_redirected_from_admin_routes_to_login(): void
    {
        $this->get(route('admin.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        $this->getJson(route('admin.dashboard'))->assertUnauthorized();
    }

    public function test_login_page_renders_with_noindex_and_csrf_field(): void
    {
        $response = $this->get(route('admin.login'));

        $response->assertOk()
            ->assertSee('Masuk ke Dashboard')
            ->assertSee('noindex, nofollow', false)
            ->assertSee('name="_token"', false);
    }

    public function test_admin_can_login_with_normalized_email_and_session_is_regenerated(): void
    {
        $this->configureSecurityTestLog();

        $user = User::factory()->create([
            'name' => 'Pembimbing Uji',
            'email' => 'pembimbing@smkbim.test',
            'password' => 'RahasiaKuat#2026',
        ]);

        $this->get(route('admin.login'))->assertOk();
        $oldSessionId = session()->getId();

        $response = $this->post(route('admin.login.store'), [
            'email' => '  PEMBIMBING@SMKBIM.TEST  ',
            'password' => 'RahasiaKuat#2026',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSessionId, session()->getId());

        $records = $this->securityLogHandler()->getRecords();
        $this->assertNotEmpty($records);
        $this->assertSame('Admin berhasil login.', $records[0]->message);
        $this->assertSame($user->id, $records[0]->context['user_id'] ?? null);
        $this->assertStringNotContainsString('RahasiaKuat#2026', json_encode($records[0]->context));
    }

    public function test_authenticated_admin_can_view_dashboard_and_is_redirected_from_login(): void
    {
        $user = User::factory()->create(['name' => 'Pembimbing Uji']);

        $this->actingAs($user)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pembimbing Uji')
            ->assertSee('Belum Ada Versi Juknis Aktif')
            ->assertSee('Ringkasan Pengajuan')
            ->assertSee('Temuan Non-AI Terkini')
            ->assertSee('Indikasi AI')
            ->assertSee('noindex, nofollow', false);

        $this->actingAs($user)
            ->get(route('admin.login'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_failed_login_logs_hash_without_plaintext_email_or_password(): void
    {
        $this->configureSecurityTestLog();

        $user = User::factory()->create([
            'email' => 'pembimbing@smkbim.test',
            'password' => 'RahasiaKuat#2026',
        ]);

        $response = $this->from(route('admin.login'))->post(route('admin.login.store'), [
            'email' => $user->email,
            'password' => 'SalahTotal#9999',
        ]);

        $response->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors([
                'email' => 'Email atau kata sandi tidak sesuai.',
            ]);
        $this->assertGuest();

        $records = $this->securityLogHandler()->getRecords();
        $this->assertNotEmpty($records);
        $contextJson = json_encode($records[0]->context) ?: '';
        $this->assertSame('Login admin gagal.', $records[0]->message);
        $this->assertSame(hash('sha256', $user->email), $records[0]->context['email_hash'] ?? null);
        $this->assertStringNotContainsString($user->email, $contextJson);
        $this->assertStringNotContainsString('SalahTotal#9999', $contextJson);
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        Event::fake([Lockout::class]);
        $this->configureSecurityTestLog();

        $user = User::factory()->create([
            'email' => 'pembimbing@smkbim.test',
            'password' => 'RahasiaKuat#2026',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post(route('admin.login.store'), [
                'email' => $user->email,
                'password' => 'SalahTerus#1234',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->post(route('admin.login.store'), [
            'email' => $user->email,
            'password' => 'RahasiaKuat#2026',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Terlalu banyak percobaan login.',
            (string) session('errors')->first('email')
        );
        $this->assertGuest();

        Event::assertDispatched(Lockout::class);

        $messages = array_map(
            static fn ($record): string => $record->message,
            $this->securityLogHandler()->getRecords()
        );
        $this->assertContains('Percobaan login admin dibatasi (rate limit).', $messages);
    }

    public function test_admin_can_logout_and_session_token_is_regenerated(): void
    {
        $this->configureSecurityTestLog();

        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();
        $oldToken = session()->token();

        $response = $this->post(route('admin.logout'));

        $response->assertRedirect(route('admin.login'))
            ->assertSessionHas('status', 'Anda telah keluar dari dashboard pembimbing.');
        $this->assertGuest();
        $this->assertNotSame($oldToken, session()->token());

        $records = $this->securityLogHandler()->getRecords();
        $this->assertNotEmpty($records);
        $this->assertSame('Admin logout.', $records[0]->message);
        $this->assertSame($user->id, $records[0]->context['user_id'] ?? null);
    }

    public function test_private_storage_disk_and_routes_are_locked_down(): void
    {
        $this->assertFalse(config('filesystems.disks.local.serve'));
        $this->assertFalse(config('filesystems.disks.private.serve'));
        $this->assertSame('private', config('filesystems.disks.private.visibility'));
        $this->assertTrue(config('filesystems.disks.private.throw'));

        $this->assertFalse(Route::has('storage.local'));
        $this->assertFalse(Route::has('storage.local.upload'));

        $this->get('/storage/dokumen-rahasia.docx')->assertNotFound();

        $this->assertFalse(is_link(public_path('storage')));
        $this->assertDirectoryDoesNotExist(public_path('storage'));

        $this->assertDirectoryExists(storage_path('app/private/submissions'));
        $this->assertDirectoryExists(storage_path('app/private/pdf-reports'));
        $this->assertDirectoryExists(storage_path('app/private/juknis'));
    }

    public function test_logging_configuration_uses_daily_stack_and_security_channel(): void
    {
        $this->assertContains('daily', config('logging.channels.stack.channels'));
        $this->assertSame('daily', config('logging.channels.daily.driver'));
        $this->assertSame('daily', config('logging.channels.security.driver'));
        $this->assertSame(30, (int) config('logging.channels.security.max_files'));
    }

    public function test_admin_user_seeder_creates_single_admin_and_is_idempotent(): void
    {
        $this->withEnvVars([
            'ADMIN_NAME' => 'Pembimbing PKL Uji',
            'ADMIN_EMAIL' => 'ADMIN.UJI@SMKBIM.TEST',
            'ADMIN_PASSWORD' => 'PasswordUjiAman#2026',
        ], function (): void {
            $seeder = new AdminUserSeeder();
            $seeder->run();
            $seeder->run();
        });

        $this->assertSame(1, User::query()->count());

        $admin = User::query()->firstOrFail();
        $this->assertSame('admin.uji@smkbim.test', $admin->email);
        $this->assertTrue(Hash::check('PasswordUjiAman#2026', $admin->password));
        $this->assertNotSame('PasswordUjiAman#2026', $admin->password);
    }

    public function test_admin_user_seeder_rejects_second_admin_account(): void
    {
        User::factory()->create(['email' => 'admin-utama@smkbim.test']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Akun admin lain sudah terdaftar.');

        $this->withEnvVars([
            'ADMIN_NAME' => 'Admin Kedua',
            'ADMIN_EMAIL' => 'admin-kedua@smkbim.test',
            'ADMIN_PASSWORD' => 'PasswordUjiAman#2026',
        ], function (): void {
            (new AdminUserSeeder())->run();
        });
    }
}
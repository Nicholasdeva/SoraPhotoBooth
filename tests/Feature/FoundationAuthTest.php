<?php

namespace Tests\Feature;

use App\Models\StripAsset;
use App\Models\StripCategory;
use App\Models\StripTemplate;
use App\Models\User;
use App\Services\TemplateVersionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FoundationAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_is_public_and_shows_the_sora_brand(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Capture')
            ->assertSee('Your Moments.')
            ->assertSee('Get Started')
            ->assertDontSee('Laravel')
            ->assertSee(route('login'));
    }

    public function test_landing_preview_uses_an_existing_active_template_overlay(): void
    {
        Storage::fake('local');
        $category = StripCategory::query()->create([
            'name' => 'Landing',
            'slug' => 'landing',
            'is_active' => true,
        ]);
        $template = StripTemplate::query()->create([
            'category_id' => $category->id,
            'name' => 'Landing preview',
            'source_type' => 'png',
            'is_active' => true,
        ]);
        $path = 'templates/'.$template->id.'/landing-preview.png';
        Storage::disk('local')->put($path, 'existing project template asset');
        StripAsset::query()->create([
            'template_id' => $template->id,
            'asset_type' => 'overlay',
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'image/png',
            'size_bytes' => 32,
            'width' => 600,
            'height' => 1800,
        ]);
        app(TemplateVersionService::class)->create($template);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('landing.preview'));

        $this->get(route('landing.preview'))
            ->assertOk()
            ->assertHeader('content-type', 'image/png');
    }

    public function test_login_page_is_available_and_uses_username_without_public_registration(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('name="_token"', false);
        $this->get(route('login'))
            ->assertSee('name="username"', false)
            ->assertDontSee('name="email"', false)
            ->assertSee('data-password-toggle', false)
            ->assertSee('data-login-spinner', false)
            ->assertDontSee('register');
    }

    public function test_staff_can_sign_in_and_is_forbidden_from_admin_dashboard(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff User',
            'username' => 'studio-staff',
            'email' => 'staff@example.test',
            'password' => 'SecurePassword!123',
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);

        $this->withSession(['url.intended' => route('admin.dashboard')])
            ->post(route('login.store'), [
                'username' => $staff->username,
                'password' => 'SecurePassword!123',
            ])->assertRedirect(route('staff.dashboard'));

        $this->get(route('staff.dashboard'))
            ->assertOk()
            ->assertViewIs('dashboard.staff.index');
        $this->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_admin_can_sign_in_but_staff_dashboard_requires_staff_role(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin User',
            'username' => 'studio-admin',
            'email' => 'admin@example.test',
            'password' => 'SecurePassword!123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->post(route('login.store'), [
            'username' => $admin->username,
            'password' => 'SecurePassword!123',
        ])->assertRedirect(route('admin.dashboard'));

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('dashboard.admin.index');
        $this->get(route('staff.dashboard'))->assertForbidden();
    }

    public function test_inactive_accounts_cannot_sign_in(): void
    {
        User::query()->create([
            'name' => 'Inactive Staff',
            'username' => 'inactive-staff',
            'email' => 'inactive@example.test',
            'password' => 'SecurePassword!123',
            'role' => User::ROLE_STAFF,
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'username' => 'inactive-staff',
            'password' => 'SecurePassword!123',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_email_is_not_accepted_as_a_login_identifier(): void
    {
        User::query()->create([
            'name' => 'Staff User',
            'username' => 'email-login-test',
            'email' => 'staff@example.test',
            'password' => 'SecurePassword!123',
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);

        $this->post(route('login.store'), [
            'username' => 'staff@example.test',
            'password' => 'SecurePassword!123',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_logout_invalidates_the_authenticated_session(): void
    {
        $staff = User::query()->create([
            'name' => 'Staff User',
            'username' => 'logout-staff',
            'email' => 'staff@example.test',
            'password' => 'SecurePassword!123',
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);

        $this->actingAs($staff)->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_local_https_reverse_proxy_forwarded_scheme_is_trusted(): void
    {
        Route::get('/test-proxy-scheme', fn (Request $request) => [
            'secure' => $request->isSecure(),
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->getJson('/test-proxy-scheme')
            ->assertOk()
            ->assertJsonPath('secure', true);
    }

    public function test_first_admin_can_be_created_with_interactive_credentials(): void
    {
        $this->artisan('app:make-admin')
            ->expectsQuestion('Admin username', 'first-admin')
            ->expectsQuestion('Admin name', 'First Admin')
            ->expectsQuestion('Admin email', 'admin@example.test')
            ->expectsQuestion('Password (at least 12 characters with mixed case, numbers, and symbols)', 'StrongPassword!123')
            ->expectsQuestion('Confirm password', 'StrongPassword!123')
            ->expectsOutputToContain('Administrator account created.')
            ->assertExitCode(0);

        $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $this->assertSame(User::ROLE_ADMIN, $admin->role);
        $this->assertSame('first-admin', $admin->username);
        $this->assertTrue(Hash::check('StrongPassword!123', $admin->password));

        $this->post(route('login.store'), [
            'username' => $admin->username,
            'password' => 'StrongPassword!123',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_username_must_be_unique_when_creating_an_admin(): void
    {
        User::query()->create([
            'name' => 'Existing Staff',
            'username' => 'taken-username',
            'email' => 'staff@example.test',
            'password' => 'SecurePassword!123',
            'role' => User::ROLE_STAFF,
            'is_active' => true,
        ]);

        $this->artisan('app:make-admin')
            ->expectsQuestion('Admin username', 'taken-username')
            ->expectsQuestion('Admin name', 'New Admin')
            ->expectsQuestion('Admin email', 'admin@example.test')
            ->expectsQuestion('Password (at least 12 characters with mixed case, numbers, and symbols)', 'StrongPassword!123')
            ->expectsQuestion('Confirm password', 'StrongPassword!123')
            ->expectsOutputToContain('The username has already been taken.')
            ->assertExitCode(1);

        $this->assertSame(0, User::query()->where('role', User::ROLE_ADMIN)->count());
    }

    public function test_admin_creation_command_refuses_to_create_a_second_admin(): void
    {
        User::query()->create([
            'name' => 'Existing Admin',
            'username' => 'existing-admin',
            'email' => 'existing-admin@example.test',
            'password' => 'SecurePassword!123',
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $this->artisan('app:make-admin')
            ->expectsOutputToContain('An administrator already exists.')
            ->assertExitCode(1);

        $this->assertSame(1, User::query()->where('role', User::ROLE_ADMIN)->count());
    }
}

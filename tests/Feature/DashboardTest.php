<?php

namespace Tests\Feature;

use App\Models\PhotoboothSession;
use App\Models\StripCategory;
use App\Models\StripTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_uses_database_totals_and_shows_admin_navigation(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $staff = $this->createUser('Staff', 'staff@example.test', User::ROLE_STAFF);
        $category = StripCategory::query()->create([
            'name' => 'Wedding',
            'slug' => 'wedding',
        ]);
        StripTemplate::query()->create([
            'category_id' => $category->id,
            'name' => 'Active template',
            'source_type' => 'designer',
            'is_active' => true,
        ]);
        PhotoboothSession::query()->create([
            'operator_id' => $staff->id,
            'status' => 'completed',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewIs('dashboard.admin.index')
            ->assertViewHas('stats', fn (array $stats): bool => $stats === [
                'sessions' => 1,
                'templates' => 1,
                'categories' => 1,
                'staff' => 1,
            ])
            ->assertSee('Selamat datang, Admin')
            ->assertSee('Manajemen Staff')
            ->assertSee('Sesi photobooth');
    }

    public function test_staff_dashboard_counts_only_their_sessions_and_active_templates(): void
    {
        $staff = $this->createUser('Staff One', 'staff-one@example.test', User::ROLE_STAFF);
        $otherStaff = $this->createUser('Staff Two', 'staff-two@example.test', User::ROLE_STAFF);
        $category = StripCategory::query()->create([
            'name' => 'Birthday',
            'slug' => 'birthday',
        ]);
        StripTemplate::query()->create([
            'category_id' => $category->id,
            'name' => 'Active template',
            'source_type' => 'designer',
            'is_active' => true,
        ]);
        StripTemplate::query()->create([
            'category_id' => $category->id,
            'name' => 'Inactive template',
            'source_type' => 'designer',
            'is_active' => false,
        ]);
        PhotoboothSession::query()->create([
            'operator_id' => $staff->id,
            'status' => 'completed',
        ]);
        PhotoboothSession::query()->create([
            'operator_id' => $otherStaff->id,
            'status' => 'completed',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertViewIs('dashboard.staff.index')
            ->assertViewHas('stats', fn (array $stats): bool => $stats === [
                'sessions' => 1,
                'templates' => 1,
            ])
            ->assertViewHas('recentSessions', fn ($sessions): bool => $sessions->count() === 1)
            ->assertSee('Halo, Staff One')
            ->assertSee('Sesi Photobooth')
            ->assertDontSee('Manajemen Staff');
    }

    public function test_placeholder_pages_remain_protected_by_role_middleware(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $staff = $this->createUser('Staff', 'staff@example.test', User::ROLE_STAFF);

        $this->actingAs($admin)
            ->get(route('admin.staff.index'))
            ->assertOk()
            ->assertViewIs('dashboard.placeholder')
            ->assertSee('Manajemen Staff');

        $this->actingAs($staff)
            ->get(route('admin.staff.index'))
            ->assertForbidden();
    }

    public function test_generic_dashboard_route_redirects_to_the_users_role_dashboard(): void
    {
        $admin = $this->createUser('Admin', 'admin@example.test', User::ROLE_ADMIN);
        $staff = $this->createUser('Staff', 'staff@example.test', User::ROLE_STAFF);

        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertRedirect(route('admin.dashboard'));

        $this->actingAs($staff)
            ->get(route('dashboard'))
            ->assertRedirect(route('staff.dashboard'));
    }

    private function createUser(string $name, string $email, string $role): User
    {
        return User::query()->create([
            'name' => $name,
            'username' => str()->slug($name),
            'email' => $email,
            'password' => 'SecurePassword!123',
            'role' => $role,
            'is_active' => true,
        ]);
    }
}

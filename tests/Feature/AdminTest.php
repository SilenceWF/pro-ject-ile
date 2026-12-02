<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use Tests\TestCase;

class AdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    public function test_pages_render_for_admins_only(): void
    {
        foreach (['/admin', '/admin/users', '/admin/users/create', '/admin/departments', '/admin/settings', '/admin/audit'] as $url) {
            $this->actingAs($this->person('admin'))->get($url)->assertOk();
            $this->actingAs($this->person('manager'))->get($url)->assertForbidden();
        }
    }

    public function test_system_check_reports_https(): void
    {
        $admin = $this->person('admin');
        config(['app.url' => 'https://projects.helios-foods.example']);
        $this->actingAs($admin)->get('http://projects.helios-foods.example/admin/settings')
            ->assertSee(__('admin.system.https_not_seen', ['url' => 'https://projects.helios-foods.example']));
        $this->actingAs($admin)->get('https://projects.helios-foods.example/admin/settings')
            ->assertDontSee(__('admin.system.https_not_seen', ['url' => 'https://projects.helios-foods.example']));
    }

    public function test_admin_sets_roles_and_departments(): void
    {
        $user = $this->person('sales');
        $quality = $this->department('quality');

        $this->actingAs($this->person('admin'))->put("/admin/users/{$user->id}", [
            'name' => $user->name, 'email' => $user->email, 'role' => 'manager', 'is_active' => 1,
            'departments' => [$quality->id], 'leads' => [$quality->id],
        ])->assertRedirect('/admin/users');

        $user->refresh();
        $this->assertSame('manager', $user->role);
        $this->assertSame([$quality->id], $user->departmentIds());
        $this->assertTrue((bool) $user->departments->first()->pivot->is_lead);
        $this->assertTrue(AuditLog::where('action', 'user.updated')->exists());
    }

    public function test_admin_cannot_lock_themselves_out(): void
    {
        $admin = $this->person('admin');
        $this->actingAs($admin)->put("/admin/users/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'role' => 'member', 'is_active' => 1])
            ->assertSessionHasErrors('role');
        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_departments_crud(): void
    {
        $admin = $this->person('admin');
        $this->actingAs($admin)->post('/admin/departments', ['name_el' => 'Τεχνικό', 'name_en' => 'Engineering', 'color' => '#334455', 'notify_email' => 'Tech@Helios-Foods.example'])->assertRedirect();
        $d = Department::where('key', 'tekhniko')->orWhere('name->en', 'Engineering')->firstOrFail();
        $this->assertSame('tech@helios-foods.example', $d->notify_email);
        $this->assertSame(['tech@helios-foods.example'], $d->notifyAddresses());

        $this->actingAs($admin)->delete("/admin/departments/{$d->id}")->assertRedirect();
        $this->assertModelMissing($d);
    }
}

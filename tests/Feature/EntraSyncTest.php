<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\EntraCandidate;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EntraSyncTest extends TestCase
{
    private User $admin;

    private array $pages = [];

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->admin = $this->person('admin');
        config(['services.microsoft.client_id' => 'client-id', 'services.microsoft.client_secret' => 'secret', 'services.microsoft.tenant' => 'tenant-id']);
        Cache::flush();
        // Registered once; each test swaps the directory through $this->pages / $this->status.
        Http::fake(function (Request $r) {
            if (str_contains($r->url(), 'login.microsoftonline.com')) {
                return Http::response(['access_token' => 'tok', 'expires_in' => 3599]);
            }
            if ($this->status !== 200) {
                return Http::response(['error' => ['code' => 'Authorization_RequestDenied', 'message' => 'Insufficient privileges']], $this->status);
            }
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            $page = (int) ($q['page'] ?? 0);
            $body = ['value' => $this->pages[$page] ?? []];
            if (isset($this->pages[$page + 1])) {
                $body['@odata.nextLink'] = 'https://graph.microsoft.com/v1.0/users?page='.($page + 1);
            }

            return Http::response($body);
        });
    }

    private function account(string $id, string $name, ?string $mail, array $overrides = []): array
    {
        return array_merge([
            'id' => $id, 'displayName' => $name, 'mail' => $mail, 'userPrincipalName' => $mail ?? $id.'@tenant.example',
            'accountEnabled' => true, 'assignedLicenses' => [['skuId' => 'sku']], 'userType' => 'Member', 'jobTitle' => null, 'department' => null,
        ], $overrides);
    }

    /** Every demo user as an enabled licensed account (three per page), plus $extra. */
    private function directory(array $extra = [], array $except = []): void
    {
        $accounts = User::whereNotIn('email', $except)->get()->map(fn (User $u) => $this->account('ms-'.$u->id, $u->name, $u->email))->all();
        $this->pages = array_chunk(array_merge($accounts, $extra), 3) ?: [[]];
    }

    private function enable(): void
    {
        app(Settings::class)->set('entra_sync', ['enabled' => true, 'exclusions' => 'shared-*']);
        app(Settings::class)->flush();
    }

    public function test_new_accounts_wait_for_approval_and_leavers_are_deactivated(): void
    {
        $this->enable();
        $this->directory();
        $this->artisan('entra:sync')->assertSuccessful(); // links everyone to their account
        $this->directory([
            $this->account('ms-new', 'Νέα Συνάδελφος', 'new.person@helios-foods.example', ['department' => 'Quality Dept', 'jobTitle' => 'QA']),
            $this->account('ms-shared', 'Shared box', 'shared-box@helios-foods.example'),
        ], except: ['sales@helios-foods.example']);

        $this->artisan('entra:sync')->assertSuccessful();

        $this->assertSame(['new.person@helios-foods.example'], EntraCandidate::pending()->pluck('email')->all());
        $this->assertFalse($this->person('sales')->is_active);
        $this->assertNotNull($this->person('quality')->microsoft_id);
        $this->assertTrue(AuditLog::where('action', 'entra.user_deactivated')->exists());

        // They come back: re-activated.
        $this->directory();
        $this->artisan('entra:sync')->assertSuccessful();
        $this->assertTrue($this->person('sales')->is_active);
    }

    public function test_admin_adds_waiting_people_with_role_and_suggested_department(): void
    {
        $this->enable();
        $this->directory([$this->account('ms-new', 'Νέα Συνάδελφος', 'new.person@helios-foods.example', ['department' => 'Quality'])]);
        $this->artisan('entra:sync')->assertSuccessful();
        $candidate = EntraCandidate::firstOrFail();
        $quality = $this->department('quality');

        $this->actingAs($this->admin)->get('/admin/entra')->assertOk()->assertSee('Νέα Συνάδελφος')
            ->assertSee('<option value="'.$quality->id.'" selected', false);

        $this->actingAs($this->admin)->post('/admin/entra/approve', [
            'ids' => [$candidate->id], 'role' => 'member', 'department' => [$candidate->id => $quality->id], 'departments' => [$this->department('rnd')->id],
        ])->assertRedirect();

        $user = User::where('email', 'new.person@helios-foods.example')->firstOrFail();
        $this->assertSame('ms-new', $user->microsoft_id);
        $this->assertEqualsCanonicalizing([$quality->id, $this->department('rnd')->id], $user->departmentIds());
        $this->assertFalse(EntraCandidate::exists());
    }

    public function test_safety_brake_stops_mass_deactivation(): void
    {
        $this->enable();
        $this->directory();
        $this->artisan('entra:sync')->assertSuccessful();
        $this->pages = [[]]; // an empty directory (wrong tenant, lost permission…) must not deactivate everyone

        $this->actingAs($this->admin)->post('/admin/entra/run')->assertRedirect();
        $this->assertSame(8, User::where('is_active', true)->count());
        $this->assertTrue(setting('entra_sync_last_run.brake'));
    }

    public function test_missing_permission_is_explained(): void
    {
        $this->enable();
        $this->status = 403;

        $this->actingAs($this->admin)->post('/admin/entra/run', ['dry_run' => 1])
            ->assertSessionHasErrors(['entra' => __('admin.entra.errors.permission')]);
    }

    public function test_dry_run_changes_nothing(): void
    {
        $this->enable();
        $this->directory();
        $this->artisan('entra:sync')->assertSuccessful();
        app(Settings::class)->set('entra_sync', ['enabled' => false]);
        app(Settings::class)->flush();
        $this->directory([], except: ['sales@helios-foods.example']);

        $this->actingAs($this->admin)->post('/admin/entra/run', ['dry_run' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($this->person('sales')->is_active);
        $this->artisan('entra:sync')->expectsOutput(__('admin.entra.cli_disabled'))->assertSuccessful();
    }
}

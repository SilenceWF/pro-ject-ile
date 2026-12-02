<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use App\Packs\PackException;
use App\Packs\PackLoader;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PackTest extends TestCase
{
    public function test_public_packs_are_valid(): void
    {
        foreach (['_skeleton', 'demo'] as $pack) {
            $this->artisan('pack:install', ['path' => base_path("packs/$pack"), '--validate-only' => true])->assertSuccessful();
        }
    }

    public function test_installing_the_demo_loads_departments_people_and_branding(): void
    {
        $this->installDemo();

        $this->assertSame(7, Department::count());
        $this->assertSame('Ποιότητα', Department::where('key', 'quality')->first()->label());
        $admin = User::where('email', 'admin@helios-foods.example')->first();
        $this->assertSame('admin', $admin->role);
        $this->assertTrue((bool) $admin->departments()->where('key', 'it')->first()->pivot->is_lead);
        $this->assertSame('#2DD4BF', setting('branding.colors.dark.primary'));
        $this->assertTrue(AuditLog::where('action', 'pack.installed')->exists());
    }

    public function test_installing_twice_updates_instead_of_duplicating(): void
    {
        $this->installDemo();
        $this->installDemo();

        $this->assertSame(7, Department::count());
        $this->assertSame(8, User::count());
    }

    public function test_problems_are_listed(): void
    {
        $dir = storage_path('framework/testing/bad-pack');
        File::deleteDirectory($dir);
        File::ensureDirectoryExists($dir);
        File::put("$dir/pack.yaml", "slug: Bad Slug\ncompany: { name: X }\nlocales: [el]\nbranding: { colors: { light: { primary: red } }, font: comic }\n");
        File::put("$dir/departments.yaml", "- { key: a, name: A }\n- { key: a, name: B }\n");
        File::put("$dir/people.csv", "name,email,role,departments\nX,not-an-email,boss,zzz\n");

        try {
            app(PackLoader::class)->read($dir);
            $this->fail('Expected a PackException');
        } catch (PackException $e) {
            $all = implode("\n", $e->errors);
            foreach (["'slug'", 'branding.colors.light.primary', 'branding.font', "duplicate key 'a'", 'not a valid email', "unknown role 'boss'", "unknown department 'zzz'"] as $needle) {
                $this->assertStringContainsString($needle, $all);
            }
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_setup_screen_installs_the_demo_and_then_disappears(): void
    {
        $this->get('/login')->assertRedirect('/setup');
        $this->post('/setup')->assertRedirect('/login');
        $this->get('/setup')->assertRedirect('/login');
    }
}

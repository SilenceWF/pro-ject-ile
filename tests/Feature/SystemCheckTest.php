<?php

namespace Tests\Feature;

use App\Support\SystemCheck;
use Tests\TestCase;

class SystemCheckTest extends TestCase
{
    public function test_a_sqlite_file_inside_the_app_folder_is_flagged(): void
    {
        $check = app(SystemCheck::class);

        // DB_DATABASE=projectile resolves to <app>/projectile: one "git add ." away from the repository.
        $this->assertTrue($check->sqliteExposed(base_path('projectile')));
        $this->assertTrue($check->sqliteExposed(public_path('data.sqlite')));

        $this->assertFalse($check->sqliteExposed(database_path('database.sqlite')));
        $this->assertFalse($check->sqliteExposed(storage_path('app/data.sqlite')));
        $this->assertFalse($check->sqliteExposed(dirname(base_path()).'/private/data.sqlite'));
        $this->assertFalse($check->sqliteExposed(':memory:'));
    }

    public function test_the_settings_page_shows_the_database_line(): void
    {
        $this->installDemo();
        $this->actingAs($this->person('admin'))->get('/admin/settings')->assertOk()->assertSee(__('admin.system.database'));
    }
}

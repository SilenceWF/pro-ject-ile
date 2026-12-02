<?php

namespace Tests;

use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Packs\PackLoader;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Install the public demo pack (fictional company) as test data. */
    protected function installDemo(): void
    {
        app(PackLoader::class)->install(base_path('packs/demo'));
        app(Settings::class)->flush();
    }

    protected function person(string $local): User
    {
        return User::where('email', str_contains($local, '@') ? $local : $local.'@helios-foods.example')->firstOrFail();
    }

    protected function department(string $key): Department
    {
        return Department::where('key', $key)->firstOrFail();
    }

    /** A project led by the demo manager, with the given departments as editors. */
    protected function project(array $departments = ['rnd'], array $attributes = []): Project
    {
        $owner = $this->person('manager');
        $project = Project::create($attributes + ['key' => 'TST', 'title' => 'Test project', 'owner_id' => $owner->id, 'visibility' => 'members']);
        $project->members()->create(['member_type' => 'user', 'member_id' => $owner->id, 'role' => 'lead']);
        foreach ($departments as $key) {
            $project->members()->create(['member_type' => 'department', 'member_id' => $this->department($key)->id, 'role' => 'editor']);
        }

        return $project->fresh();
    }

    protected function enableMail(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'projects@helios-foods.example']);
        app(Settings::class)->set('mail', ['sending_enabled' => true]);
        app(Settings::class)->flush();
    }
}

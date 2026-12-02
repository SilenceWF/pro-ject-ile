<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Project;
use Tests\TestCase;

class ProjectAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    public function test_department_members_see_the_project_others_do_not(): void
    {
        $project = $this->project(['quality']);

        $this->actingAs($this->person('quality'))->get('/projects/TST')->assertOk()->assertSee('Test project');
        $this->actingAs($this->person('sales'))->get('/projects/TST')->assertForbidden();
        $this->actingAs($this->person('sales'))->get('/projects')->assertDontSee('Test project');
        $this->actingAs($this->person('quality'))->get('/projects')->assertSee('Test project');
    }

    public function test_public_projects_are_readable_by_everyone_but_editable_only_by_members(): void
    {
        $project = $this->project(['quality'], ['visibility' => 'public']);
        $sales = $this->person('sales');

        $this->actingAs($sales)->get('/projects/TST')->assertOk();
        $this->actingAs($sales)->post('/projects/TST/tasks', ['title' => 'Sneaky'])->assertForbidden();
        $this->actingAs($this->person('quality'))->post('/projects/TST/tasks', ['title' => 'Fine'])->assertRedirect();
        $this->assertSame(['Fine'], $project->tasks()->pluck('title')->all());
    }

    public function test_auditor_reads_everything_and_changes_nothing(): void
    {
        $this->project(['quality']);
        $auditor = $this->person('auditor');

        $this->actingAs($auditor)->get('/projects/TST')->assertOk();
        $this->actingAs($auditor)->get('/admin')->assertOk();
        $this->actingAs($auditor)->get('/admin/audit')->assertOk();
        $this->actingAs($auditor)->get('/admin/settings')->assertForbidden();
        $this->actingAs($auditor)->post('/projects/TST/tasks', ['title' => 'No'])->assertForbidden();
        $this->actingAs($auditor)->post('/projects/TST/comments', ['body' => 'No'])->assertForbidden();
    }

    public function test_only_managers_and_admins_create_projects(): void
    {
        $data = ['title' => 'Νέο', 'key' => 'new', 'color' => '#F08A24', 'visibility' => 'members', 'status' => 'active', 'departments' => [$this->department('rnd')->id]];

        $this->actingAs($this->person('quality'))->post('/projects', $data)->assertForbidden();
        $this->actingAs($this->person('manager'))->post('/projects', $data)->assertRedirect('/projects/NEW');

        $project = Project::where('key', 'NEW')->firstOrFail();
        $this->assertSame(4, $project->statuses()->count());
        $this->assertTrue($project->members()->where('member_type', 'department')->exists());
        $this->assertSame('lead', $project->roleFor($this->person('manager')));
        $this->assertTrue(AuditLog::where('action', 'project.created')->where('subject_id', $project->id)->exists());
    }

    public function test_key_must_be_latin_and_unique(): void
    {
        $this->project();
        $manager = $this->person('manager');
        $base = ['title' => 'X', 'color' => '#F08A24', 'visibility' => 'members', 'status' => 'active'];

        $this->actingAs($manager)->post('/projects', $base + ['key' => 'ΝΠΔ'])->assertSessionHasErrors('key');
        $this->actingAs($manager)->post('/projects', $base + ['key' => 'tst'])->assertSessionHasErrors('key');
    }

    public function test_lead_manages_members_and_changes_are_audited(): void
    {
        $project = $this->project(['rnd']);
        $manager = $this->person('manager');
        $sales = $this->person('sales');

        $this->actingAs($this->person('quality'))->post('/projects/TST/members', ['member' => 'user:'.$sales->id, 'role' => 'viewer'])->assertForbidden();
        $this->actingAs($manager)->post('/projects/TST/members', ['member' => 'user:'.$sales->id, 'role' => 'viewer'])->assertRedirect();
        $this->assertSame('viewer', $project->fresh()->roleFor($sales));
        $this->assertTrue(AuditLog::where('action', 'member.added')->exists());

        $member = $project->members()->where('member_type', 'user')->where('member_id', $sales->id)->first();
        $this->actingAs($manager)->delete("/projects/TST/members/{$member->id}")->assertRedirect();
        $this->assertNull($project->fresh()->roleFor($sales));
    }

    public function test_archived_projects_are_read_only(): void
    {
        $this->project(['rnd']);
        $manager = $this->person('manager');

        $this->actingAs($manager)->post('/projects/TST/archive')->assertRedirect('/projects');
        $this->actingAs($manager)->post('/projects/TST/tasks', ['title' => 'Late'])->assertForbidden();
        $this->actingAs($manager)->get('/projects')->assertDontSee('Test project');
        $this->actingAs($manager)->get('/projects?scope=archived')->assertSee('Test project');
    }

    public function test_only_admin_deletes_and_must_type_the_key(): void
    {
        $this->project();

        $this->actingAs($this->person('manager'))->delete('/projects/TST', ['confirm' => 'TST'])->assertForbidden();
        $this->actingAs($this->person('admin'))->delete('/projects/TST', ['confirm' => 'NOPE'])->assertSessionHasErrors('confirm');
        $this->actingAs($this->person('admin'))->delete('/projects/TST', ['confirm' => 'TST'])->assertRedirect('/projects');
        $this->assertFalse(Project::exists());
        $this->assertTrue(AuditLog::where('action', 'project.deleted')->exists());
    }

    public function test_every_view_renders(): void
    {
        $project = $this->project(['rnd']);
        $this->actingAs($this->person('manager'))->post('/projects/TST/tasks', ['title' => 'Dated', 'start_date' => today()->toDateString(), 'due_date' => today()->addDays(3)->toDateString()]);

        foreach (['list', 'board', 'gantt', 'calendar', 'activity'] as $view) {
            $this->actingAs($this->person('manager'))->get("/projects/TST?view=$view")->assertOk()->assertSee('Dated');
        }
        $this->actingAs($this->person('manager'))->get('/')->assertOk();
    }
}

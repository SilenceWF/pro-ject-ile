<?php

namespace Tests\Feature;

use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Task;
use App\Notifications\Mentioned;
use App\Notifications\TaskAssigned;
use App\Notifications\TaskStatusChanged;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->project(['rnd', 'quality']);
    }

    private function task(array $data = []): Task
    {
        $this->actingAs($this->person('manager'))->post('/projects/TST/tasks', $data + ['title' => 'Task'])->assertRedirect();

        return Task::latest('id')->firstOrFail();
    }

    public function test_tasks_are_numbered_per_project(): void
    {
        $a = $this->task(['title' => 'A']);
        $b = $this->task(['title' => 'B']);

        $this->assertSame(['TST-1', 'TST-2'], [$a->code(), $b->code()]);
        $this->assertSame('open', $a->status->key);
    }

    public function test_assignment_notifies_the_person_and_department(): void
    {
        Notification::fake();
        $quality = $this->person('quality');

        $this->task(['assignee_id' => $quality->id]);
        Notification::assertSentTo($quality, TaskAssigned::class);

        $this->task(['department_id' => $this->department('rnd')->id]);
        Notification::assertNotSentTo($this->person('manager'), TaskAssigned::class); // the actor is skipped
    }

    public function test_done_and_blocked_notify_the_lead_and_set_completed_at(): void
    {
        Notification::fake();
        $task = $this->task(['assignee_id' => $this->person('quality')->id]);
        $done = $task->project->statuses()->where('category', 'done')->first();

        $this->actingAs($this->person('quality'))->patchJson("/tasks/{$task->id}", ['status_id' => $done->id])->assertOk();

        $this->assertNotNull($task->fresh()->completed_at);
        Notification::assertSentTo($this->person('manager'), TaskStatusChanged::class);
    }

    public function test_assignee_without_edit_rights_updates_status_but_not_ownership(): void
    {
        $sales = $this->person('sales');
        $task = $this->task(['assignee_id' => $sales->id]); // sales is not a project member
        $doing = $task->project->statuses()->where('category', 'doing')->first();

        $this->actingAs($sales)->get("/tasks/{$task->id}")->assertForbidden(); // cannot see the project at all

        $task->project->members()->create(['member_type' => 'user', 'member_id' => $sales->id, 'role' => 'viewer']);
        $this->actingAs($sales)->patch("/tasks/{$task->id}", ['status_id' => $doing->id, 'title' => 'Renamed', 'assignee_id' => null])->assertRedirect();

        $task->refresh();
        $this->assertSame($doing->id, $task->status_id);
        $this->assertSame('Task', $task->title);
        $this->assertSame($sales->id, $task->assignee_id);
    }

    public function test_board_move_places_the_card_between_neighbours(): void
    {
        $a = $this->task(['title' => 'A']);
        $b = $this->task(['title' => 'B']);
        $c = $this->task(['title' => 'C']);
        $doing = $a->project->statuses()->where('category', 'doing')->first();

        $this->actingAs($this->person('manager'))->postJson("/tasks/{$a->id}/move", ['status_id' => $doing->id])->assertOk();
        $this->actingAs($this->person('manager'))->postJson("/tasks/{$c->id}/move", ['status_id' => $doing->id, 'after' => $a->id])->assertOk();

        $order = Task::where('status_id', $doing->id)->orderBy('position')->pluck('title')->all();
        $this->assertSame(['C', 'A'], $order);
    }

    public function test_dates_and_dependencies_are_validated(): void
    {
        $a = $this->task(['title' => 'A']);
        $b = $this->task(['title' => 'B']);
        $manager = $this->person('manager');

        $this->actingAs($manager)->patch("/tasks/{$a->id}", ['start_date' => '2026-05-10', 'due_date' => '2026-05-01'])->assertSessionHasErrors('due_date');
        $this->actingAs($manager)->post("/tasks/{$b->id}/dependencies", ['depends_on_id' => $a->id])->assertRedirect();
        $this->actingAs($manager)->post("/tasks/{$a->id}/dependencies", ['depends_on_id' => $b->id])->assertSessionHasErrors('depends_on_id');
        $this->assertSame([$a->id], $b->dependencies()->pluck('tasks.id')->all());
    }

    public function test_subtasks_checklist_and_overdue(): void
    {
        $parent = $this->task(['title' => 'Parent', 'due_date' => today_local()->subDay()->toDateString()]);
        $child = $this->task(['title' => 'Child', 'parent_id' => $parent->id]);
        $this->actingAs($this->person('manager'))->post("/tasks/{$parent->id}/checklist", ['title' => 'Check'])->assertRedirect();

        $this->assertSame($parent->id, $child->parent_id);
        $this->assertTrue($parent->fresh()->isOverdue());
        $this->assertSame(1, Task::overdue()->count());
        $this->actingAs($this->person('manager'))->get("/tasks/{$parent->id}")->assertOk()->assertSee('Child')->assertSee('Check');
    }

    public function test_attachments_are_private_to_the_project(): void
    {
        Storage::fake('local');
        $task = $this->task();

        $this->actingAs($this->person('quality'))->post("/tasks/{$task->id}/attachments", [
            'files' => [UploadedFile::fake()->create('spec.pdf', 12, 'application/pdf')],
        ])->assertRedirect();
        $file = Attachment::firstOrFail();
        Storage::disk('local')->assertExists($file->path);

        $this->actingAs($this->person('quality'))->get("/attachments/{$file->id}")->assertOk();
        $this->actingAs($this->person('sales'))->get("/attachments/{$file->id}")->assertForbidden();
        $this->actingAs($this->person('quality'))->post("/tasks/{$task->id}/attachments", [
            'files' => [UploadedFile::fake()->create('run.exe', 1)],
        ])->assertSessionHasErrors();
        $this->assertTrue(AuditLog::where('action', 'attachment.added')->exists());
    }

    public function test_mentions_notify_project_people(): void
    {
        Notification::fake();
        $task = $this->task();

        $this->actingAs($this->person('manager'))->post("/tasks/{$task->id}/comments", ['body' => 'Δες το @Ελένη Καραγιάννη παρακαλώ'])->assertRedirect();

        Notification::assertSentTo($this->person('quality'), Mentioned::class);
        Notification::assertNotSentTo($this->person('sales'), Mentioned::class);
    }

    public function test_deleting_a_task_is_audited(): void
    {
        $task = $this->task();
        $this->actingAs($this->person('quality'))->delete("/tasks/{$task->id}")->assertRedirect('/projects/TST');

        $this->assertFalse(Task::exists());
        $this->assertTrue(AuditLog::where('action', 'task.deleted')->exists());
    }

    public function test_my_work_lists_tasks_of_my_departments(): void
    {
        $this->task(['title' => 'For quality', 'department_id' => $this->department('quality')->id]);
        $this->task(['title' => 'For rnd', 'department_id' => $this->department('rnd')->id]);

        $this->actingAs($this->person('quality'))->get('/')->assertSee('For quality')->assertDontSee('For rnd');
    }
}

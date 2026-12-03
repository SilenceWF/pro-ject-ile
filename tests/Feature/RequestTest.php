<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Process;
use App\Models\Project;
use App\Models\Task;
use App\Notifications\RequestUpdate;
use App\Processes\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RequestTest extends TestCase
{
    private array $answers = [
        'product' => 'Μπάρα με μέλι', 'kind' => 'Νέο', 'customer' => 'Πελάτης Α', 'market' => 'Ελλάδα',
        'description' => 'Μπάρα 40 g χωρίς ζάχαρη', 'claims' => ['Vegan'], 'target_price' => '0,40 €/τεμ',
        'annual_volume' => '100.000 τεμ', 'sample_date' => '2027-01-15', 'priority' => 'Υψηλή', 'notes' => 'Μόνο για συντονιστή',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function submit(array $override = []): Project
    {
        $this->actingAs($this->person('sales'))->post('/requests/product-request', ['data' => array_merge($this->answers, $override)])
            ->assertRedirect('/requests')->assertSessionHasNoErrors();

        return Project::latest('id')->firstOrFail();
    }

    private function formTeam(Project $p, array $departments = ['rnd', 'production']): void
    {
        $this->actingAs($this->person('manager'))->post("/request/{$p->key}/team", ['departments' => $departments, 'assignee' => ['rnd' => $this->person('manager')->id]])->assertRedirect();
    }

    public function test_demo_process_is_installed_with_its_coordinator(): void
    {
        $process = Process::where('key', 'product-request')->firstOrFail();
        $this->assertSame(1, $process->currentVersion->version);
        $this->assertTrue($process->isCoordinator($this->person('manager')));

        $this->installDemo(); // unchanged definition: no new version
        $this->assertSame(1, $process->versions()->count());
    }

    public function test_submission_is_checked_on_the_server(): void
    {
        $sales = $this->person('sales');
        $this->actingAs($sales)->post('/requests/product-request', ['data' => ['product' => 'X']])
            ->assertSessionHasErrors(['data.kind', 'data.description', 'data.annual_volume', 'data.sample_date']);
        $this->actingAs($sales)->post('/requests/product-request', ['data' => array_merge($this->answers, ['kind' => 'Ίσως', 'sample_date' => 'αύριο'])])
            ->assertSessionHasErrors(['data.kind', 'data.sample_date']);
        $this->assertFalse(Project::exists());
    }

    public function test_conditional_fields_are_kept_only_when_they_apply(): void
    {
        $p = $this->submit(['kind' => 'Νέο', 'code' => 'SHOULD-GO']);
        $this->assertArrayNotHasKey('code', $p->request_data);

        $q = $this->submit(['kind' => 'Υπάρχον', 'code' => 'ABC-1']);
        $this->assertSame('ABC-1', $q->request_data['code']);
    }

    public function test_submission_numbers_notifies_and_records(): void
    {
        Notification::fake();
        Storage::fake('local');
        $this->actingAs($this->person('sales'))->post('/requests/product-request', [
            'data' => $this->answers, 'files' => [UploadedFile::fake()->create('spec.pdf', 10, 'application/pdf')],
        ])->assertRedirect('/requests');
        $second = $this->submit();
        $first = Project::orderBy('id')->first();

        $year = today_local()->format('Y');
        $this->assertSame(["PR-$year-001", "PR-$year-002"], [$first->key, $second->key]);
        $this->assertSame('Μπάρα με μέλι', $first->title);
        $this->assertSame('new', $first->request_status);
        $this->assertSame('request', $first->stage_key);
        $this->assertSame(1, $first->attachments()->count());
        Notification::assertSentTo($this->person('manager'), RequestUpdate::class, fn ($n) => $n->event === 'submitted');
        Notification::assertSentTo($this->person('sales'), RequestUpdate::class, fn ($n) => $n->event === 'received');
        $this->assertTrue(AuditLog::where('action', 'request.submitted')->exists());
    }

    public function test_coordinator_forms_the_team_without_duplicate_tasks(): void
    {
        $p = $this->submit();
        $this->formTeam($p);
        $p->refresh();

        $this->assertSame('active', $p->request_status);
        $this->assertSame('review', $p->stage_key);
        $this->assertSame(3, $p->tasks()->count()); // rnd 2 + production 1
        $this->assertSame($this->person('manager')->id, $p->tasks()->where('source_key', 'proc:rnd:0')->value('assignee_id'));

        $this->formTeam($p, ['rnd', 'production', 'quality']); // add a department later
        $this->assertSame(4, $p->tasks()->count());
        $this->assertTrue($p->members()->where('member_type', 'department')->where('member_id', $this->department('quality')->id)->exists());
    }

    public function test_only_coordinators_steer(): void
    {
        $p = $this->submit();
        $this->actingAs($this->person('quality'))->post("/request/{$p->key}/team", ['departments' => ['rnd']])->assertForbidden();
        $this->actingAs($this->person('sales'))->post("/request/{$p->key}/stage", ['stage' => 'costing'])->assertForbidden();
        $this->actingAs($this->person('admin'))->post("/request/{$p->key}/stage", ['stage' => 'costing'])->assertRedirect();
        $this->assertSame('costing', $p->fresh()->stage_key);
    }

    public function test_departments_see_only_their_fields_and_tasks(): void
    {
        $p = $this->submit();
        $this->formTeam($p, ['rnd', 'logistics']);
        $logistics = $this->person('logistics');

        $page = $this->actingAs($logistics)->get("/projects/{$p->key}?view=request")->assertOk();
        $page->assertSee('Ελλάδα')            // market: rnd, logistics, quality
            ->assertSee('100.000 τεμ')       // annual volume: logistics
            ->assertDontSee('Μπάρα 40 g')    // description: rnd, production, quality
            ->assertDontSee('0,40 €/τεμ')    // target price: rnd, procurement
            ->assertDontSee('Μόνο για συντονιστή'); // coordinator only

        $rndTask = $p->tasks()->where('source_key', 'proc:rnd:0')->firstOrFail();
        $this->actingAs($logistics)->get("/tasks/{$rndTask->id}")->assertForbidden();
        $this->actingAs($logistics)->get("/projects/{$p->key}?view=list")->assertOk()->assertDontSee($rndTask->title);

        // The PDF record is filtered the same way.
        $pdf = $this->actingAs($logistics)->get("/request/{$p->key}/record.pdf")->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));

        $this->actingAs($this->person('manager'))->get("/projects/{$p->key}?view=request")->assertSee('Μπάρα 40 g')->assertSee('Μόνο για συντονιστή');
        $this->actingAs($this->person('quality'))->get("/projects/{$p->key}")->assertForbidden(); // not in the team
    }

    public function test_requester_follows_but_does_not_see_internal_work(): void
    {
        $p = $this->submit();
        $this->formTeam($p);
        $sales = $this->person('sales');

        $this->actingAs($sales)->get("/projects/{$p->key}")->assertOk()->assertSee('Μόνο για συντονιστή');
        $this->actingAs($sales)->get("/projects/{$p->key}?view=list")->assertOk()->assertDontSee('Ανάπτυξη δείγματος');
        $task = $p->tasks()->firstOrFail();
        $this->actingAs($sales)->get("/tasks/{$task->id}")->assertForbidden();
        $this->actingAs($sales)->get("/projects/{$p->key}/export.xlsx")->assertForbidden();
        $this->actingAs($sales)->get('/requests')->assertSee($p->key);
        $this->actingAs($this->person('quality'))->get('/requests')->assertDontSee($p->key);
    }

    public function test_info_request_and_reply(): void
    {
        Notification::fake();
        $p = $this->submit();
        $this->actingAs($this->person('manager'))->post("/request/{$p->key}/info", ['question' => 'Ποιο βάρος;'])->assertRedirect();
        $this->assertSame('info', $p->fresh()->request_status);
        Notification::assertSentTo($this->person('sales'), RequestUpdate::class, fn ($n) => $n->event === 'info');

        $this->actingAs($this->person('quality'))->post("/request/{$p->key}/reply", ['answer' => 'x'])->assertForbidden();
        $this->actingAs($this->person('sales'))->post("/request/{$p->key}/reply", ['answer' => '40 γραμμάρια'])->assertRedirect();

        $p->refresh();
        $this->assertSame('new', $p->request_status); // no team yet
        $this->assertSame('40 γραμμάρια', $p->comments()->value('body'));
        Notification::assertSentTo($this->person('manager'), RequestUpdate::class, fn ($n) => $n->event === 'reply');
    }

    public function test_stages_decision_and_closing_are_recorded(): void
    {
        Notification::fake();
        $p = $this->submit();
        $this->formTeam($p);
        $manager = $this->person('manager');

        $this->actingAs($manager)->post("/request/{$p->key}/stage", ['stage' => 'decision'])->assertRedirect();
        $this->actingAs($manager)->post("/request/{$p->key}/decision", ['decision' => 'accepted_with_changes', 'note' => 'Με 35 g'])->assertRedirect();
        Notification::assertSentTo($this->person('sales'), RequestUpdate::class, fn ($n) => $n->event === 'stage');
        $this->actingAs($manager)->post("/request/{$p->key}/close", ['status' => 'done'])->assertRedirect();

        $p->refresh();
        // The demo process has a flow, so closing early keeps the stage it reached.
        $this->assertSame(['done', 'decision', 'accepted_with_changes'], [$p->request_status, $p->stage_key, $p->decision]);
        $this->assertNotNull($p->archived_at);
        $this->assertSame(['request', 'review', 'decision'], $p->stageLog()->pluck('stage_key')->all());
        $this->assertTrue(AuditLog::where('action', 'request.decision')->exists());

        // Closed requests are read-only.
        $this->actingAs($manager)->post("/request/{$p->key}/stage", ['stage' => 'review'])->assertForbidden();
        $task = $p->tasks()->first();
        $this->assertFalse($task->canUpdate($manager));
    }

    public function test_rejecting_decision_rejects_the_request(): void
    {
        Notification::fake();
        $p = $this->submit();
        $this->actingAs($this->person('manager'))->post("/request/{$p->key}/decision", ['decision' => 'rejected', 'note' => 'Εκτός στρατηγικής'])->assertRedirect();

        $p->refresh();
        $this->assertSame(['rejected', 'rejected', 'cancelled'], [$p->request_status, $p->decision, $p->status]);
        $this->assertNotNull($p->archived_at);
        Notification::assertSentTo($this->person('sales'), RequestUpdate::class, fn ($n) => $n->event === 'status' && $n->text === 'Εκτός στρατηγικής');
        $this->actingAs($this->person('manager'))->get('/requests/product-request/coordination')->assertSee(__('ui.request.archive'));
    }

    public function test_coordination_screen_and_excel(): void
    {
        $p = $this->submit();
        $this->formTeam($p);
        Task::where('project_id', $p->id)->first()->update(['due_date' => today_local()->subDay()]);

        $this->actingAs($this->person('manager'))->get('/requests/product-request/coordination')->assertOk()->assertSee($p->title);
        $this->actingAs($this->person('quality'))->get('/requests/product-request/coordination')->assertForbidden();
        $this->actingAs($this->person('auditor'))->get('/requests/product-request/coordination')->assertOk();
        $xlsx = $this->actingAs($this->person('manager'))->get('/requests/product-request/export.xlsx')->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->streamedContent());
        $this->actingAs($this->person('sales'))->get('/requests/product-request/new')->assertOk()->assertSee('Μπάρα δημητριακών με μέλι', false);
    }

    public function test_schema_lists_problems(): void
    {
        [, $errors] = app(Schema::class)->normalise([
            'key' => 'Bad Key', 'numbering' => 'X',
            'departments' => [['key' => 'nope']],
            'stages' => [['name' => 'Only one']],
            'steps' => [['fields' => [
                ['key' => 'a', 'type' => 'choice', 'label' => 'A'],
                ['key' => 'b', 'label' => 'B', 'when' => ['field' => 'zzz', 'in' => ['x']], 'departments' => ['rnd']],
            ]]],
        ], ['rnd']);
        $all = implode("\n", $errors);
        foreach (["'key' is required", "'numbering'", "unknown department 'nope'", 'at least two stages', "needs 'options'", 'not an earlier field', "department 'rnd' is not one of"] as $needle) {
            $this->assertStringContainsString($needle, $all);
        }
    }
}

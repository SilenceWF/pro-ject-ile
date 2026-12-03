<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Notifications\RequestUpdate;
use App\Processes\Schema;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * The demo "product request" has every kind of branch: Review forks into Costing and Packaging,
 * Packaging only for new products, Costing needs procurement's tasks, Decision waits for both,
 * needs a decision and routes by it.
 */
class FlowTest extends TestCase
{
    private array $answers = [
        'product' => 'Μπάρα με μέλι', 'kind' => 'Νέο', 'description' => 'Μπάρα 40 g',
        'annual_volume' => '100.000 τεμ', 'sample_date' => '2027-01-15', 'priority' => 'Υψηλή',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function started(array $override = []): Project
    {
        $this->actingAs($this->person('sales'))->post('/requests/product-request', ['data' => array_merge($this->answers, $override)])->assertSessionHasNoErrors();
        $p = Project::latest('id')->firstOrFail();
        $this->actingAs($this->person('manager'))->post("/request/{$p->key}/team", ['departments' => ['rnd', 'production', 'procurement']])->assertRedirect();

        return $p->refresh();
    }

    private function complete(Project $p, string $stage, ?string $override = null)
    {
        return $this->actingAs($this->person('manager'))->post("/request/{$p->key}/complete", array_filter(['stage' => $stage, 'override' => $override]));
    }

    private function open(Project $p): array
    {
        return ProjectStage::where('project_id', $p->id)->whereNull('left_at')->orderBy('id')->pluck('stage_key')->all();
    }

    private function finishTasks(Project $p, string $dept): void
    {
        $done = $p->statuses()->where('category', 'done')->first();
        $p->tasks()->whereHas('department', fn ($d) => $d->where('key', $dept))->update(['status_id' => $done->id]);
    }

    public function test_fork_join_gates_and_routes_run_the_whole_way(): void
    {
        Notification::fake();
        $p = $this->started();
        $this->assertSame(['review'], $this->open($p));

        // Fork: both branches open, the owners in the team hear about it.
        $this->complete($p, 'review')->assertSessionHasNoErrors();
        $this->assertSame(['costing', 'packaging'], $this->open($p));
        $this->assertSame('costing', $p->fresh()->stage_key);
        Notification::assertSentTo($this->person('procurement'), RequestUpdate::class, fn ($n) => $n->event === 'stage_opened');
        Notification::assertNotSentTo($this->person('quality'), RequestUpdate::class, fn ($n) => $n->event === 'stage_opened'); // quality is not in the team

        // Gate: procurement has open tasks; an override needs a reason and is audited.
        $this->complete($p, 'costing')->assertSessionHasErrors('gate');
        $this->assertSame(['costing', 'packaging'], $this->open($p));
        $this->complete($p, 'costing', 'Η προσφορά ήρθε με email')->assertSessionHasNoErrors();
        $this->assertSame('override', ProjectStage::where('project_id', $p->id)->where('stage_key', 'costing')->value('outcome'));
        $this->assertTrue(AuditLog::where('action', 'request.gate_override')->exists());

        // Join: Decision waits for Packaging.
        $this->assertSame(['packaging'], $this->open($p));
        $this->complete($p, 'packaging');
        $this->assertSame(['decision'], $this->open($p));

        // Decision gate, then the route back to Costing.
        $this->complete($p, 'decision')->assertSessionHasErrors('gate');
        $this->actingAs($this->person('manager'))->post("/request/{$p->key}/decision", ['decision' => 'accepted_with_changes']);
        $this->complete($p, 'decision')->assertSessionHasNoErrors();
        $this->assertSame(['costing'], $this->open($p));

        // Second round: tasks done, no other branch open, so Decision opens straight away.
        $this->finishTasks($p, 'procurement');
        $this->complete($p, 'costing')->assertSessionHasNoErrors();
        $this->assertSame(['decision'], $this->open($p));
        $this->actingAs($this->person('manager'))->post("/request/{$p->key}/decision", ['decision' => 'accepted']);
        $this->complete($p, 'decision');
        $this->assertSame(['sample'], $this->open($p));

        $this->complete($p, 'sample');
        $this->complete($p, 'launch')->assertSessionHas('status', __('ui.flow.completed_end', ['stage' => 'Παραγωγή']));
        $this->assertSame([], $this->open($p));
        $this->actingAs($this->person('manager'))->get("/projects/{$p->key}?view=request")->assertOk()->assertSee(__('ui.flow.ready'));

        $this->actingAs($this->person('manager'))->post("/request/{$p->key}/close", ['status' => 'done']);
        $this->assertSame(['done', 'launch'], [$p->fresh()->request_status, $p->fresh()->stage_key]);
    }

    public function test_a_stage_is_skipped_by_the_answers(): void
    {
        $p = $this->started(['kind' => 'Υπάρχον']);
        $this->complete($p, 'review');

        $this->assertSame(['costing'], $this->open($p));
        $skipped = ProjectStage::where('project_id', $p->id)->where('stage_key', 'packaging')->firstOrFail();
        $this->assertTrue((bool) $skipped->skipped);
        $this->assertNotNull($skipped->left_at);

        // Nothing else to wait for: Decision opens when Costing is done.
        $this->finishTasks($p, 'procurement');
        $this->complete($p, 'costing');
        $this->assertSame(['decision'], $this->open($p));

        $this->actingAs($this->person('manager'))->get("/request/{$p->key}/record.pdf")->assertOk();
    }

    public function test_the_page_shows_the_diagram_and_the_open_stages(): void
    {
        $p = $this->started();
        $this->complete($p, 'review');
        $this->actingAs($this->person('manager'))->get("/projects/{$p->key}?view=request")->assertOk()
            ->assertSee('flowDiagram', false)->assertSee(__('ui.flow.open_now'))->assertSee(__('ui.flow.override'));
    }

    public function test_only_coordinators_complete_and_only_open_stages(): void
    {
        $p = $this->started();
        $this->actingAs($this->person('sales'))->post("/request/{$p->key}/complete", ['stage' => 'review'])->assertForbidden();
        $this->complete($p, 'sample')->assertSessionHasErrors('stage');
        $this->assertSame(['review'], $this->open($p));
    }

    public function test_jump_closes_every_open_stage(): void
    {
        $p = $this->started();
        $this->complete($p, 'review');
        $this->actingAs($this->person('manager'))->post("/request/{$p->key}/stage", ['stage' => 'sample', 'note' => 'Έτοιμη συνταγή']);

        $this->assertSame(['sample'], $this->open($p));
        $this->assertSame(2, ProjectStage::where('project_id', $p->id)->where('outcome', 'jump')->count());
        $this->assertSame('Έτοιμη συνταγή', ProjectStage::where('project_id', $p->id)->where('stage_key', 'packaging')->value('note'));
    }

    public function test_schema_checks_the_flow(): void
    {
        [, $errors] = app(Schema::class)->normalise([
            'key' => 'flow', 'name' => 'Flow', 'numbering' => 'F-{###}',
            'departments' => [['key' => 'rnd']],
            'decisions' => ['accepted'],
            'stages' => [
                ['key' => 'a', 'name' => 'A', 'next' => ['nowhere']],
                ['key' => 'b', 'name' => 'B', 'when' => ['field' => 'title', 'in' => ['x']], 'routes' => ['maybe' => 'end'], 'requires' => ['tasks_done' => ['sales']]],
                ['key' => 'c', 'name' => 'C', 'next' => ['c']],
            ],
            'steps' => [['fields' => [['key' => 'title', 'label' => 'Title']]]],
        ], ['rnd', 'sales']);
        $all = implode("\n", $errors);
        foreach (["'nowhere' is not a stage", "decision 'maybe'", "department 'sales' is not one of the process", "'title', which is not a choice field", "stage 'b' can never be reached", "stage 'a' never leads to the end"] as $needle) {
            $this->assertStringContainsString($needle, $all);
        }
    }
}

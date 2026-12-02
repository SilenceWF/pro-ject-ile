<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Process;
use App\Packs\PackLoader;
use App\Services\Requests;
use Tests\TestCase;

class ProcessBuilderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function createBlank(string $key = 'it-request'): Process
    {
        $this->actingAs($this->person('admin'))->post('/admin/processes', ['name_el' => 'Αίτημα IT', 'name_en' => 'IT request', 'key' => $key])
            ->assertRedirect("/admin/processes/$key/builder");

        return Process::where('key', $key)->firstOrFail();
    }

    /** A complete draft: two steps, a conditional field and a field only IT sees. */
    private function itDraft(): array
    {
        return [
            'name' => ['el' => 'Αίτημα IT', 'en' => 'IT request'],
            'numbering' => 'IT-{YYYY}-{###}',
            'title_field' => 'subject',
            'departments' => [['key' => 'it', 'default' => true, 'tasks' => [['el' => 'Έλεγχος', 'en' => 'Check']]], ['key' => 'quality', 'default' => false, 'tasks' => []]],
            'steps' => [
                ['name' => ['el' => 'Αίτημα', 'en' => ''], 'fields' => [
                    ['key' => 'subject', 'type' => 'text', 'label' => ['el' => 'Θέμα', 'en' => ''], 'required' => true, 'departments' => 'all'],
                    ['key' => 'kind', 'type' => 'choice', 'label' => ['el' => 'Είδος', 'en' => 'Kind'], 'options' => [
                        ['value' => 'hardware', 'label' => ['el' => 'Εξοπλισμός', 'en' => '']], ['value' => 'access', 'label' => ['el' => 'Πρόσβαση', 'en' => 'Access']],
                    ], 'departments' => 'all'],
                ]],
                ['name' => ['el' => 'Λεπτομέρειες', 'en' => ''], 'fields' => [
                    ['key' => 'device', 'type' => 'text', 'label' => ['el' => 'Συσκευή', 'en' => ''], 'when' => ['field' => 'kind', 'in' => ['hardware'], 'not' => null], 'departments' => 'all'],
                    ['key' => 'it_note', 'type' => 'textarea', 'label' => ['el' => 'Σημείωση IT', 'en' => ''], 'departments' => ['it']],
                ]],
            ],
            'stages' => [
                ['key' => 'submitted', 'name' => ['el' => 'Υποβολή', 'en' => ''], 'owners' => ['coordinator']],
                ['key' => 'work', 'name' => ['el' => 'Υλοποίηση', 'en' => ''], 'ref' => ['el' => 'Π-IT §3', 'en' => ''], 'owners' => ['it']],
                ['key' => 'done', 'name' => ['el' => 'Ολοκλήρωση', 'en' => ''], 'owners' => ['coordinator']],
            ],
            'decisions' => [['key' => 'accepted', 'label' => ['el' => 'Αποδοχή', 'en' => ''], 'rejects' => false], ['key' => 'rejected', 'label' => ['el' => 'Απόρριψη', 'en' => ''], 'rejects' => true]],
            'record' => ['title' => ['el' => '', 'en' => ''], 'signatures' => [['el' => 'Υπεύθυνος IT', 'en' => '']]],
        ];
    }

    public function test_only_admins_reach_the_builder(): void
    {
        foreach (['manager', 'quality', 'auditor'] as $who) {
            $this->actingAs($this->person($who))->get('/admin/processes/product-request/builder')->assertForbidden();
            $this->actingAs($this->person($who))->get('/admin/processes/create')->assertForbidden();
        }
        $this->actingAs($this->person('admin'))->get('/admin/processes/product-request/builder')->assertOk()->assertSee('processBuilder', false);
        $this->actingAs($this->person('admin'))->get('/admin/processes/create')->assertOk();
    }

    public function test_a_new_process_is_a_hidden_draft_until_published(): void
    {
        $process = $this->createBlank();

        $this->assertFalse($process->isPublished());
        $this->assertFalse($process->is_active);
        $this->assertSame('title', $process->draft['title_field']);
        $this->assertTrue(AuditLog::where('action', 'process.created')->exists());
        $this->actingAs($this->person('admin'))->get('/admin/processes')->assertOk()->assertSee('Αίτημα IT')->assertSee(__('admin.builder.unpublished'));
        $this->actingAs($this->person('admin'))->get('/admin/processes/it-request')->assertRedirect('/admin/processes/it-request/builder');
        $this->actingAs($this->person('sales'))->get('/requests/it-request/new')->assertNotFound();
        $this->actingAs($this->person('sales'))->get('/requests')->assertDontSee('Αίτημα IT');
    }

    public function test_a_copy_starts_from_the_existing_definition(): void
    {
        $this->actingAs($this->person('admin'))->post('/admin/processes', ['name_el' => 'Αντίγραφο', 'key' => 'copy', 'from' => 'product-request'])->assertRedirect();
        $copy = Process::where('key', 'copy')->first();
        $source = Process::where('key', 'product-request')->first()->definition();

        $this->assertSame('copy', $copy->draft['key']);
        $this->assertSame(['el' => 'Αντίγραφο'], $copy->draft['name']);
        $this->assertSame(array_column($source->stages(), 'key'), array_column($copy->draft['stages'], 'key'));
        $this->assertArrayNotHasKey('coordinators', $copy->draft);
    }

    public function test_keys_must_be_unique_and_well_formed(): void
    {
        $admin = $this->person('admin');
        $this->actingAs($admin)->post('/admin/processes', ['name_el' => 'X', 'key' => 'product-request'])->assertSessionHasErrors('key');
        $this->actingAs($admin)->post('/admin/processes', ['name_el' => 'X', 'key' => 'Κακό κλειδί'])->assertSessionHasErrors('key');
    }

    public function test_saving_a_draft_reports_problems_with_their_place(): void
    {
        $process = $this->createBlank();
        $draft = $this->itDraft();
        $draft['steps'][1]['fields'][0]['when']['field'] = 'it_note';
        $draft['steps'][0]['fields'][1]['options'] = [];
        $draft['stages'] = [$draft['stages'][0]];

        $res = $this->actingAs($this->person('admin'))->putJson("/admin/processes/{$process->key}/draft", ['definition' => $draft, 'rev' => 1])->assertOk();

        $this->assertSame(2, $res->json('rev'));
        $paths = array_column($res->json('issues'), 'path');
        $this->assertContains('steps.1.fields.0', $paths);
        $this->assertContains('steps.0.fields.1', $paths);
        $this->assertContains('stages', $paths);
        $this->assertStringContainsString('δύο στάδια', collect($res->json('issues'))->firstWhere('path', 'stages')['message']);
        $this->assertSame('it-request', $process->fresh()->draft['key']);
    }

    public function test_an_old_revision_cannot_overwrite_a_newer_draft(): void
    {
        $process = $this->createBlank();
        $admin = $this->person('admin');
        $this->actingAs($admin)->putJson("/admin/processes/{$process->key}/draft", ['definition' => $this->itDraft(), 'rev' => 1])->assertOk();

        $this->actingAs($admin)->putJson("/admin/processes/{$process->key}/draft", ['definition' => ['name' => ['el' => 'Παλιό']], 'rev' => 1])
            ->assertStatus(409)->assertJsonFragment(['message' => __('admin.builder.conflict', ['name' => $admin->name, 'time' => local_dt($process->fresh()->draft_updated_at, 'H:i')])]);
        $this->assertSame('Αίτημα IT', $process->fresh()->draft['name']['el']);
    }

    public function test_preview_renders_the_real_form_without_a_submit_target(): void
    {
        $process = $this->createBlank();
        $html = $this->actingAs($this->person('admin'))->post("/admin/processes/{$process->key}/preview", ['definition' => $this->itDraft()])->assertOk()->getContent();

        $this->assertStringContainsString('Συσκευή', $html);
        $this->assertStringContainsString('Εξοπλισμός', $html);
        $this->assertStringContainsString('preview:it-request', $html);
        $this->assertStringNotContainsString(route('requests.store', $process), $html);
    }

    public function test_first_publish_activates_and_the_request_follows_the_draft(): void
    {
        $process = $this->createBlank();
        $admin = $this->person('admin');
        $this->actingAs($admin)->putJson("/admin/processes/{$process->key}/draft", ['definition' => $this->itDraft(), 'rev' => 1])->assertOk()->assertJson(['issues' => []]);

        $this->actingAs($admin)->post("/admin/processes/{$process->key}/publish", ['activate' => '1'])->assertRedirect('/admin/processes/it-request')->assertSessionHasNoErrors();

        $process->refresh();
        $this->assertTrue($process->isPublished());
        $this->assertTrue($process->is_active);
        $this->assertNull($process->draft);
        $this->assertSame(1, $process->currentVersion->version);
        $this->assertSame('admin', $process->currentVersion->source);
        $def = $process->definition();
        $this->assertSame(['el' => 'Εξοπλισμός'], $def->field('kind')['options'][0]['label']);
        $this->assertSame(['it'], $def->field('it_note')['departments']);
        $this->assertSame(['el' => 'Π-IT §3'], $def->stage('work')['ref']);
        $this->assertTrue(AuditLog::where('action', 'process.version')->exists());

        $project = app(Requests::class)->submit($process, ['subject' => 'Νέο laptop', 'kind' => 'hardware', 'device' => 'Laptop', 'it_note' => 'x'], [], $this->person('sales'));
        $this->assertSame('IT-'.today_local()->format('Y').'-001', $project->key);
        $this->assertSame('Νέο laptop', $project->title);
        $this->actingAs($this->person('sales'))->get('/requests/it-request/new')->assertOk()->assertSee('Συσκευή');
    }

    public function test_publishing_with_problems_is_refused(): void
    {
        $process = $this->createBlank();
        $this->actingAs($this->person('admin'))->post("/admin/processes/{$process->key}/publish")->assertSessionHasErrors();
        $this->assertFalse($process->fresh()->isPublished());
    }

    public function test_a_new_version_leaves_running_requests_on_theirs(): void
    {
        $process = Process::where('key', 'product-request')->first();
        $running = app(Requests::class)->submit($process, ['product' => 'X', 'kind' => 'Νέο', 'description' => 'd', 'annual_volume' => '1', 'sample_date' => '2027-01-01'], [], $this->person('sales'));
        $admin = $this->person('admin');
        $coordinators = $process->definition()->d['coordinators'];

        $this->actingAs($admin)->get('/admin/processes/product-request/builder')->assertOk();
        $draft = $process->draftOrCurrent();
        $draft['stages'][] = ['key' => 'archive', 'name' => ['el' => 'Αρχειοθέτηση'], 'owners' => ['coordinator']];
        $this->actingAs($admin)->putJson('/admin/processes/product-request/draft', ['definition' => $draft, 'rev' => 0])->assertOk()->assertJson(['issues' => []]);
        $this->actingAs($admin)->get('/admin/processes/product-request')->assertSee(__('admin.builder.continue'));
        $this->actingAs($admin)->post('/admin/processes/product-request/publish')->assertSessionHasNoErrors();

        $process->refresh();
        $this->assertSame(2, $process->currentVersion->version);
        $this->assertSame('archive', $process->definition()->lastStage());
        $this->assertSame($coordinators, $process->definition()->d['coordinators']);
        $this->assertSame(1, $running->fresh()->processVersion->version);
        $this->assertNotSame('archive', $running->fresh()->definition()->lastStage());
    }

    public function test_discard_and_delete(): void
    {
        $admin = $this->person('admin');
        $draft = Process::where('key', 'product-request')->first()->draftOrCurrent();
        $this->actingAs($admin)->putJson('/admin/processes/product-request/draft', ['definition' => $draft, 'rev' => 0])->assertOk();
        $this->actingAs($admin)->delete('/admin/processes/product-request/draft')->assertRedirect();
        $this->assertNull(Process::where('key', 'product-request')->first()->draft);
        $this->actingAs($admin)->delete('/admin/processes/product-request')->assertForbidden();

        $this->createBlank('temp');
        $this->actingAs($admin)->delete('/admin/processes/temp')->assertRedirect('/admin/processes');
        $this->assertNull(Process::where('key', 'temp')->first());
        $this->assertTrue(AuditLog::where('action', 'process.deleted')->exists());
        $this->assertTrue(AuditLog::where('action', 'process.draft_discarded')->exists());
    }

    public function test_reinstalling_the_pack_keeps_the_draft(): void
    {
        $admin = $this->person('admin');
        $draft = Process::where('key', 'product-request')->first()->draftOrCurrent();
        $draft['name'] = ['el' => 'Αλλαγμένο'];
        $this->actingAs($admin)->putJson('/admin/processes/product-request/draft', ['definition' => $draft, 'rev' => 0])->assertOk();

        app(PackLoader::class)->install(base_path('packs/demo'));

        $this->assertSame(['el' => 'Αλλαγμένο'], Process::where('key', 'product-request')->first()->draft['name']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Process;
use App\Models\WikiPage;
use App\Models\WikiSpace;
use App\Notifications\Mentioned;
use App\Services\Requests;
use App\Services\Tasks;
use App\Wiki\Document;
use App\Wiki\Renderer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WikiTest extends TestCase
{
    private WikiSpace $quality;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        // A company space: everyone reads, the Quality department writes.
        $this->quality = WikiSpace::create(['key' => 'quality', 'name' => ['el' => 'Διαδικασίες Ποιότητας'], 'visibility' => 'company']);
        $this->quality->members()->create(['member_type' => 'department', 'member_id' => $this->department('quality')->id, 'role' => 'editor']);
    }

    private static function doc(string ...$paragraphs): array
    {
        return ['type' => 'doc', 'content' => array_map(fn ($t) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $t]]], $paragraphs)];
    }

    private function newPage(WikiSpace $space, string $title, array $body, string $who = 'quality'): WikiPage
    {
        $this->actingAs($this->person($who))->postJson("/wiki/{$space->key}/pages", ['title' => $title, 'body' => $body])->assertOk();

        return $space->pages()->where('title', $title)->firstOrFail();
    }

    public function test_company_space_reading_and_writing(): void
    {
        $page = $this->newPage($this->quality, 'Έλεγχος παραλαβής', self::doc('Βήμα 1: θερμοκρασία.'));
        $this->assertSame(1, $page->revision);
        $this->assertSame('elegchos-paralavis', $page->slug);

        $this->actingAs($this->person('sales'))->get($page->url())->assertOk()->assertSee('Βήμα 1: θερμοκρασία.');
        $this->actingAs($this->person('sales'))->postJson('/wiki/quality/pages', ['title' => 'X', 'body' => self::doc('x')])->assertForbidden();
        $this->actingAs($this->person('auditor'))->postJson('/wiki/quality/pages', ['title' => 'X', 'body' => self::doc('x')])->assertForbidden();
        $this->actingAs($this->person('admin'))->postJson('/wiki/quality/pages', ['title' => 'Από admin', 'body' => self::doc('x')])->assertOk();

        // Members only: someone outside does not even see it.
        $this->quality->update(['visibility' => 'members']);
        $this->actingAs($this->person('sales'))->get($page->url())->assertForbidden();
        $this->actingAs($this->person('sales'))->get('/wiki')->assertDontSee('Διαδικασίες Ποιότητας');
        $this->actingAs($this->person('auditor'))->get($page->url())->assertOk();
    }

    public function test_project_wiki_follows_the_project_and_requests_have_none(): void
    {
        $project = $this->project(['production']);
        $this->actingAs($this->person('manager'))->get("/projects/{$project->key}?view=wiki")->assertRedirect();
        $space = WikiSpace::where('project_id', $project->id)->firstOrFail();

        $page = $this->newPage($space, 'Σημειώσεις συνάντησης', self::doc('Απόφαση: δείγματα την Τρίτη.'), 'production');
        $this->actingAs($this->person('quality'))->get($page->url())->assertForbidden();
        $this->actingAs($this->person('auditor'))->get($page->url())->assertOk();
        $this->assertTrue($project->activities()->where('action', 'wiki.page_created')->exists());

        $request = app(Requests::class)->submit(Process::where('key', 'product-request')->first(),
            ['product' => 'X', 'kind' => 'Νέο', 'description' => 'd', 'annual_volume' => '1', 'sample_date' => '2027-01-01'], [], $this->person('sales'));
        $this->actingAs($this->person('manager'))->get("/projects/{$request->key}?view=wiki")->assertOk()->assertDontSee('/wiki/');
        $this->assertFalse(WikiSpace::where('project_id', $request->id)->exists());
    }

    public function test_every_project_tab_has_a_label(): void
    {
        $user = $this->person('manager');
        $project = $this->project(['production']);
        foreach (['el', 'en'] as $locale) {
            $user->forceFill(['locale' => $locale])->save();
            $this->withSession(['locale' => $locale])->actingAs($user)->get("/projects/{$project->key}")->assertOk()
                ->assertSee("/projects/{$project->key}?view=wiki", false)->assertDontSee('ui.project.');
        }
    }

    public function test_only_allowed_content_is_rendered(): void
    {
        $evil = ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'Κλικ', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]],
                ['type' => 'text', 'text' => ' <script>alert(2)</script> '],
                ['type' => 'text', 'text' => 'καλό', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://example.com', 'onclick' => 'x()']]]],
            ]],
            ['type' => 'image', 'attrs' => ['src' => 'https://evil.example/track.png']],
            ['type' => 'iframe', 'attrs' => ['src' => 'https://evil.example']],
            ['type' => 'heading', 'attrs' => ['level' => 1, 'style' => 'x'], 'content' => [['type' => 'text', 'text' => 'Τίτλος']]],
        ]];
        $page = $this->newPage($this->quality, 'Δοκιμή', $evil);
        $html = $this->actingAs($this->person('sales'))->get($page->url())->assertOk()->getContent();

        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(2)', $html);
        $this->assertStringNotContainsString('evil.example', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
        $this->assertStringContainsString('<h2>Τίτλος</h2>', $html);
        $this->assertSame(['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Τίτλος']]], $page->body['content'][1]);
    }

    public function test_saving_creates_versions_detects_conflicts_compares_and_restores(): void
    {
        $page = $this->newPage($this->quality, 'Οδηγία', self::doc('Πρώτη γραμμή.'));
        $qa = $this->person('quality');
        $this->actingAs($qa)->putJson("/wiki/quality/{$page->slug}", ['title' => 'Οδηγία', 'body' => self::doc('Πρώτη γραμμή.', 'Δεύτερη γραμμή.'), 'summary' => 'Προσθήκη', 'base' => 1])
            ->assertOk()->assertJson(['revision' => 2]);

        // Someone still editing version 1 cannot overwrite version 2.
        $this->actingAs($this->person('admin'))->putJson("/wiki/quality/{$page->slug}", ['title' => 'Οδηγία', 'body' => self::doc('Άλλο'), 'base' => 1])->assertStatus(409);
        $this->assertSame(2, $page->fresh()->revision);

        $this->actingAs($qa)->get("/wiki/quality/{$page->slug}/compare?from=1&to=2")->assertOk()->assertSee('Δεύτερη γραμμή.');
        $this->actingAs($qa)->get("/wiki/quality/{$page->slug}/history")->assertOk()->assertSee('Προσθήκη');

        $this->actingAs($qa)->post("/wiki/quality/{$page->slug}/history/1/restore")->assertRedirect();
        $page->refresh();
        $this->assertSame(3, $page->revision);
        $this->assertStringNotContainsString('Δεύτερη', $page->body_text);
        $this->assertSame(3, $page->revisions()->count());
        $this->actingAs($this->person('sales'))->post("/wiki/quality/{$page->slug}/history/1/restore")->assertForbidden();
    }

    public function test_task_codes_and_page_references_become_links_for_who_may_open_them(): void
    {
        $project = $this->project(['production']);
        $task = app(Tasks::class)->create($project, ['title' => 'Δοκιμή γραμμής'], $this->person('manager'));
        $target = $this->newPage($this->quality, 'Έλεγχος παραλαβής', self::doc('...'));
        $page = $this->newPage($this->quality, 'Γενικά', self::doc("Δες {$task->code()} και [[Έλεγχος παραλαβής]]."));

        $html = (new Renderer($this->person('production'), $this->quality))->html($page->body);
        $this->assertStringContainsString('href="'.route('tasks.show', $task).'"', $html);
        $this->assertStringContainsString('href="'.$target->url().'"', $html);

        $html = (new Renderer($this->person('sales'), $this->quality))->html($page->body);
        $this->assertStringNotContainsString(route('tasks.show', $task), $html);
        $this->assertStringContainsString($task->code(), $html);

        // Backlinks: the target knows who points to it, filtered by access.
        $this->assertSame([$page->id], $target->backlinks()->pluck('wiki_pages.id')->all());
        $this->actingAs($this->person('sales'))->get($target->url())->assertSee('Γενικά');
    }

    public function test_search_finds_only_what_the_user_may_read(): void
    {
        $this->newPage($this->quality, 'Ψύξη', self::doc('Θερμοκρασία ψυγείου 4°C.'));
        $project = $this->project(['production']);
        $space = WikiSpace::forProject($project);
        $this->newPage($space, 'Μυστικό project', self::doc('Θερμοκρασία ψησίματος.'), 'production');

        $this->actingAs($this->person('sales'))->get('/wiki/search?q=Θερμοκρασία')->assertOk()->assertSee('Ψύξη')->assertDontSee('Μυστικό project');
        $this->actingAs($this->person('production'))->get('/wiki/search?q=Θερμοκρασία')->assertSee('Ψύξη')->assertSee('Μυστικό project');
        $this->actingAs($this->person('sales'))->getJson('/wiki/titles.json?q=Μυστικό')->assertOk()->assertJsonCount(0);
        // Without accents or capitals, on any database.
        $this->actingAs($this->person('sales'))->get('/wiki/search?q=ΨΥΓΕΙΟΥ')->assertSee('Ψύξη');
        $this->actingAs($this->person('sales'))->get('/wiki/search?q=θερμοκρασια')->assertSee('Ψύξη');
    }

    public function test_trash_restore_and_purge(): void
    {
        $parent = $this->newPage($this->quality, 'Γονική', self::doc('a'));
        $child = $this->newPage($this->quality, 'Παιδί', self::doc('b'));
        $this->actingAs($this->person('quality'))->postJson("/wiki/quality/{$child->slug}/move", ['parent_id' => $parent->id])->assertOk();
        $this->actingAs($this->person('quality'))->postJson("/wiki/quality/{$parent->slug}/move", ['parent_id' => $child->id])->assertStatus(422);

        $this->actingAs($this->person('quality'))->delete("/wiki/quality/{$parent->slug}")->assertSessionHasErrors('page');
        $this->actingAs($this->person('quality'))->delete("/wiki/quality/{$child->slug}")->assertRedirect();
        $this->assertSoftDeleted($child);
        $this->actingAs($this->person('quality'))->get('/wiki/quality/trash')->assertSee('Παιδί');
        $this->actingAs($this->person('quality'))->post("/wiki/quality/trash/{$child->id}")->assertRedirect();
        $this->assertNotSoftDeleted($child);

        $this->actingAs($this->person('quality'))->delete("/wiki/quality/{$child->slug}");
        $this->actingAs($this->person('quality'))->delete("/wiki/quality/trash/{$child->id}")->assertForbidden();
        $this->actingAs($this->person('admin'))->delete("/wiki/quality/trash/{$child->id}")->assertRedirect();
        $this->assertNull(WikiPage::withTrashed()->find($child->id));
        $this->assertTrue(AuditLog::where('action', 'wiki.page_purged')->exists());
    }

    public function test_files_follow_the_space_and_pdf_exports(): void
    {
        Storage::fake('local');
        $page = $this->newPage($this->quality, 'Με εικόνα', self::doc('x'));
        $res = $this->actingAs($this->person('quality'))->post('/wiki/quality/files', ['file' => UploadedFile::fake()->image('a.png'), 'page_id' => $page->id], ['Accept' => 'application/json'])->assertOk();
        $src = $res->json('src');
        $this->actingAs($this->person('quality'))->putJson("/wiki/quality/{$page->slug}", ['title' => 'Με εικόνα', 'base' => 1,
            'body' => ['type' => 'doc', 'content' => [['type' => 'image', 'attrs' => ['src' => $src, 'alt' => 'a.png']]]]])->assertOk();
        $this->assertStringContainsString('src="'.$src.'"', $this->actingAs($this->person('sales'))->get($page->url())->getContent());
        $this->actingAs($this->person('sales'))->get($src)->assertOk();

        $this->quality->update(['visibility' => 'members']);
        $this->actingAs($this->person('sales'))->get($src)->assertForbidden();
        $this->actingAs($this->person('sales'))->get("/wiki/quality/{$page->slug}/pdf")->assertForbidden();
        $this->actingAs($this->person('quality'))->get("/wiki/quality/{$page->slug}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertTrue(AuditLog::where('action', 'export.wiki_pdf')->exists());
    }

    public function test_comments_mention_only_people_who_can_read(): void
    {
        Notification::fake();
        $this->quality->update(['visibility' => 'members']);
        $page = $this->newPage($this->quality, 'Συζήτηση', self::doc('x'));
        $sales = $this->person('sales');
        $admin = $this->person('admin');
        $this->actingAs($this->person('quality'))->post("/wiki/quality/{$page->slug}/comments", ['body' => "@{$sales->name} και @{$admin->name} δείτε"])->assertRedirect();

        Notification::assertSentTo($admin, Mentioned::class);
        Notification::assertNotSentTo($sales, Mentioned::class);
        $this->actingAs($this->person('auditor'))->post("/wiki/quality/{$page->slug}/comments", ['body' => 'x'])->assertForbidden();
    }

    public function test_admin_manages_spaces(): void
    {
        $admin = $this->person('admin');
        $this->actingAs($admin)->post('/admin/wiki', ['name_el' => 'Οδηγοί IT', 'color' => '#2563EB', 'visibility' => 'members'])->assertRedirect('/admin/wiki/odigoi-it');
        $space = WikiSpace::where('key', 'odigoi-it')->firstOrFail();
        $this->actingAs($admin)->put('/admin/wiki/odigoi-it', ['name_el' => 'Οδηγοί IT', 'color' => '#2563EB', 'visibility' => 'members',
            'members' => [['type' => 'user', 'id' => $this->person('sales')->id, 'role' => 'reader'], ['type' => 'department', 'id' => $this->department('it')->id, 'role' => 'editor']]])->assertRedirect();
        $this->assertSame(2, $space->members()->count());
        $this->assertTrue(AuditLog::where('action', 'wiki.space_updated')->exists());
        $this->actingAs($this->person('sales'))->get('/wiki/odigoi-it')->assertOk();
        $this->actingAs($this->person('sales'))->get('/wiki/odigoi-it/new')->assertForbidden();
        $this->actingAs($this->person('manager'))->get('/admin/wiki')->assertForbidden();
        $this->actingAs($admin)->delete('/admin/wiki/odigoi-it')->assertRedirect();
        $this->assertNull(WikiSpace::where('key', 'odigoi-it')->first());
    }

    public function test_spaces_around_links_are_kept(): void
    {
        $body = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Δες και '], ['type' => 'text', 'text' => 'αυτό', 'marks' => [['type' => 'link', 'attrs' => ['href' => '/wiki/quality/x']]]], ['type' => 'text', 'text' => ' τέλος.'],
        ]]]];
        $page = $this->newPage($this->quality, 'Κενά', $body);
        $this->assertSame('Δες και ', $page->body['content'][0]['content'][0]['text']);
        $this->assertSame(' τέλος.', $page->body['content'][0]['content'][2]['text']);
    }

    public function test_document_text_for_search_and_diff(): void
    {
        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Βήματα']]],
            ['type' => 'taskList', 'content' => [['type' => 'taskItem', 'attrs' => ['checked' => true], 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Ζύγιση']]]]]]],
            ['type' => 'table', 'content' => [['type' => 'tableRow', 'content' => [
                ['type' => 'tableHeader', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Α']]]]],
                ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Β']]]]],
            ]]]],
        ]];
        $this->assertSame("## Βήματα\n[x] Ζύγιση\nΑ | Β", Document::text(Document::clean($doc)));
    }
}

<?php

namespace Tests\Feature;

use App\Mail\DailyDigest;
use App\Models\AuditLog;
use App\Models\Process;
use App\Services\Requests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

class ProcessAdminTest extends TestCase
{
    private Process $process;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->process = Process::where('key', 'product-request')->firstOrFail();
    }

    public function test_admin_sets_coordinators(): void
    {
        $quality = $this->person('quality');
        $this->actingAs($this->person('admin'))->get('/admin/processes')->assertOk()->assertSee('Αίτημα νέου προϊόντος');
        $this->actingAs($this->person('admin'))->post('/admin/processes/product-request/coordinators', ['users' => [$quality->id]])->assertRedirect();

        $this->assertTrue($this->process->isCoordinator($quality));
        $this->assertFalse($this->process->isCoordinator($this->person('manager')));
        $this->actingAs($quality)->get('/requests/product-request/coordination')->assertOk();
        $this->actingAs($this->person('manager'))->get('/admin/processes')->assertForbidden();
        $this->assertTrue(AuditLog::where('action', 'process.coordinators')->exists());
    }

    public function test_editing_default_tasks_creates_a_version_running_requests_keep_theirs(): void
    {
        $running = app(Requests::class)->submit($this->process, ['product' => 'X', 'kind' => 'Νέο', 'description' => 'd', 'annual_volume' => '1', 'sample_date' => '2027-01-01'], [], $this->person('sales'));

        $this->actingAs($this->person('admin'))->post('/admin/processes/product-request/tasks', [
            'tasks' => ['rnd' => "Νέα εργασία | New task\nΔεύτερη", 'production' => ''], 'default' => ['rnd'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->process->refresh();
        $this->assertSame(2, $this->process->currentVersion->version);
        $this->assertSame(['el' => 'Νέα εργασία', 'en' => 'New task'], $this->process->definition()->department('rnd')['tasks'][0]);
        $this->assertSame(1, $running->fresh()->processVersion->version);
        $this->assertSame(2, count($running->fresh()->definition()->department('rnd')['tasks']));
    }

    public function test_yaml_download_and_upload_round_trip(): void
    {
        $yaml = $this->actingAs($this->person('admin'))->get('/admin/processes/product-request/download')->assertOk()->getContent();
        $d = Yaml::parse($yaml);
        $d['numbering'] = 'NP-{YYYY}-{####}';
        $file = UploadedFile::fake()->createWithContent('p.yaml', Yaml::dump($d, 8, 2));

        $this->actingAs($this->person('admin'))->post('/admin/processes/product-request/upload', ['file' => $file])->assertSessionHasNoErrors();
        $this->assertSame('NP-'.today_local()->format('Y').'-0001', $this->process->fresh()->nextNumber());

        $bad = UploadedFile::fake()->createWithContent('p.yaml', "key: other\nname: X\n");
        $this->actingAs($this->person('admin'))->post('/admin/processes/product-request/upload', ['file' => $bad])->assertSessionHasErrors('file');
    }

    public function test_coordinators_get_new_requests_in_the_morning_summary(): void
    {
        Mail::fake();
        $this->enableMail();
        app(Requests::class)->submit($this->process, ['product' => 'Νέο κράκερ', 'kind' => 'Νέο', 'description' => 'd', 'annual_volume' => '1', 'sample_date' => '2027-01-01'], [], $this->person('sales'));
        Carbon::setTestNow(Carbon::parse('2026-12-02 07:00', 'UTC'));

        $this->artisan('digest:send')->assertSuccessful();
        Mail::assertSent(DailyDigest::class, fn (DailyDigest $m) => $m->hasTo('manager@helios-foods.example') && $m->digest['new_requests']->first()->title === 'Νέο κράκερ');
        Carbon::setTestNow();
    }
}

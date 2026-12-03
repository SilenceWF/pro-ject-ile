<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Process;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Services\Requests;
use App\Services\Tasks;
use App\Support\Duration;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class TimeTrackingTest extends TestCase
{
    private Project $project;

    private Task $task;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->project = $this->project(['production', 'quality']);
        $this->task = app(Tasks::class)->create($this->project, ['title' => 'Συνταγή', 'department_id' => $this->department('production')->id, 'estimate_hours' => 2], $this->person('manager'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function log(string $who, string $duration, ?string $date = null, ?Task $task = null)
    {
        return $this->actingAs($this->person($who))->post('/tasks/'.($task ?? $this->task)->id.'/time', ['date' => $date ?? today_local()->toDateString(), 'duration' => $duration]);
    }

    public function test_durations_are_read_the_way_people_type_them(): void
    {
        foreach (['1:30' => 90, '1.5' => 90, '1,5' => 90, '90m' => 90, '2h' => 120, '1h 15m' => 75, '0:05' => 5, 'abc' => null, '' => null] as $text => $minutes) {
            $this->assertSame($minutes, Duration::parse($text), $text);
        }
        $this->assertSame('1:05', Duration::format(65));
    }

    public function test_timer_starts_stops_and_only_one_runs(): void
    {
        $worker = $this->person('production');
        $other = app(Tasks::class)->create($this->project, ['title' => 'Δεύτερη', 'department_id' => $this->department('production')->id], $this->person('manager'));

        Carbon::setTestNow(now());
        $this->actingAs($worker)->post("/tasks/{$this->task->id}/timer")->assertRedirect();
        $this->actingAs($worker)->get('/')->assertSee($this->task->code());

        Carbon::setTestNow(now()->addMinutes(25));
        $this->actingAs($worker)->post("/tasks/{$other->id}/timer")->assertRedirect();
        $this->assertSame(25, TimeEntry::where('task_id', $this->task->id)->value('minutes'));
        $this->assertSame(1, TimeEntry::where('user_id', $worker->id)->whereNull('minutes')->count());

        Carbon::setTestNow(now()->addMinutes(10));
        $this->actingAs($worker)->post('/timer/stop')->assertRedirect()->assertSessionHas('status');
        $this->assertSame(10, TimeEntry::where('task_id', $other->id)->value('minutes'));
        $this->assertSame(0, TimeEntry::whereNull('minutes')->count());
    }

    public function test_a_forgotten_timer_stops_at_the_limit(): void
    {
        $worker = $this->person('production');
        Carbon::setTestNow(now());
        $this->actingAs($worker)->post("/tasks/{$this->task->id}/timer");
        Carbon::setTestNow(now()->addHours(20));
        $this->actingAs($worker)->post('/timer/stop')->assertSessionHas('status', __('ui.time.capped', ['hours' => 12]));
        $this->assertSame(12 * 60, TimeEntry::value('minutes'));
    }

    public function test_manual_entries_are_checked(): void
    {
        $this->log('production', '1:30')->assertSessionHasNoErrors();
        $this->assertSame(90, TimeEntry::sum('minutes'));
        $this->log('production', 'πολύ')->assertSessionHasErrors('duration');
        $this->log('production', '1:00', today_local()->addDay()->toDateString())->assertSessionHasErrors('date');
        $this->log('production', '23:00')->assertSessionHasErrors('duration'); // over 24 h in the day
        $this->assertSame(90, TimeEntry::sum('minutes'));
    }

    public function test_only_people_who_work_on_the_task_log_time(): void
    {
        $this->log('auditor', '1:00')->assertForbidden();
        $this->log('sales', '1:00')->assertForbidden();
        $this->actingAs($this->person('auditor'))->post("/tasks/{$this->task->id}/timer")->assertForbidden();

        app(Settings::class)->set('time', ['enabled' => false, 'lock_days' => 14, 'max_timer_hours' => 12]);
        app(Settings::class)->flush();
        $this->log('production', '1:00')->assertForbidden();
    }

    public function test_locked_days_are_for_admins_only_and_audited(): void
    {
        $old = today_local()->subDays(20)->toDateString();
        $this->log('production', '1:00', $old)->assertForbidden();
        $this->log('production', '1:00', today_local()->subDays(3)->toDateString())->assertSessionHasNoErrors();
        $entry = TimeEntry::firstOrFail();

        Carbon::setTestNow(now()->addDays(20));
        $this->actingAs($this->person('production'))->patch("/time/{$entry->id}", ['date' => $entry->work_date->toDateString(), 'duration' => '2:00'])->assertForbidden();
        $this->actingAs($this->person('production'))->delete("/time/{$entry->id}")->assertForbidden();

        $this->actingAs($this->person('admin'))->patch("/time/{$entry->id}", ['date' => $entry->work_date->toDateString(), 'duration' => '2:00', 'note' => 'Διόρθωση'])->assertSessionHasNoErrors();
        $this->assertSame(120, $entry->fresh()->minutes);
        $log = AuditLog::where('action', 'time.corrected')->firstOrFail();
        $this->assertSame($this->person('production')->id, $log->target_user_id);
        $this->assertSame(60, $log->metadata['before']['minutes']);
        $this->assertSame(120, $log->metadata['after']['minutes']);
    }

    public function test_own_recent_entries_change_without_an_audit_entry(): void
    {
        $this->log('production', '1:00');
        $entry = TimeEntry::firstOrFail();
        $this->actingAs($this->person('quality'))->patch("/time/{$entry->id}", ['date' => today_local()->toDateString(), 'duration' => '3:00'])->assertForbidden();
        $this->actingAs($this->person('production'))->patch("/time/{$entry->id}", ['date' => today_local()->toDateString(), 'duration' => '0:45'])->assertSessionHasNoErrors();
        $this->assertSame(45, $entry->fresh()->minutes);
        $this->actingAs($this->person('production'))->delete("/time/{$entry->id}")->assertRedirect();
        $this->assertSame(0, TimeEntry::count());
        $this->assertFalse(AuditLog::where('action', 'time.corrected')->exists());
    }

    public function test_weekly_sheet_sets_the_day_total_and_keeps_other_entries(): void
    {
        $worker = $this->person('production');
        $date = today_local()->toDateString();
        $this->log('production', '1:00');

        $this->actingAs($worker)->putJson('/time/cell', ['task_id' => $this->task->id, 'date' => $date, 'duration' => '2:30'])->assertOk()->assertJson(['minutes' => 150, 'text' => '2:30']);
        $this->assertSame(150, (int) TimeEntry::sum('minutes'));
        $this->assertSame(90, TimeEntry::where('source', 'sheet')->value('minutes'));

        $this->actingAs($worker)->putJson('/time/cell', ['task_id' => $this->task->id, 'date' => $date, 'duration' => '0:30'])->assertStatus(422);
        $this->actingAs($worker)->putJson('/time/cell', ['task_id' => $this->task->id, 'date' => $date, 'duration' => '1:00'])->assertOk();
        $this->assertFalse(TimeEntry::where('source', 'sheet')->exists());

        $this->actingAs($worker)->get('/time')->assertOk()->assertSee($this->task->code())->assertSee('Συνταγή');
        $this->actingAs($this->person('sales'))->putJson('/time/cell', ['task_id' => $this->task->id, 'date' => $date, 'duration' => '1:00'])->assertForbidden();
    }

    public function test_only_the_person_leads_and_admins_see_whose_hours(): void
    {
        $this->log('production', '1:30');

        // A member sees totals on the task and in the project, never the list of who logged what.
        $quality = $this->person('quality');
        $this->actingAs($quality)->get("/tasks/{$this->task->id}")->assertOk()->assertSee('1:30')
            ->assertSee(__('ui.time.totals_only'))->assertDontSee(__('ui.time.entries'));
        $this->actingAs($quality)->get("/projects/{$this->project->key}?view=time")->assertOk()->assertSee('1:30')->assertDontSee(__('ui.time.by_person'));

        // The person sees their own entries; the lead and the admin see everyone's; the auditor only totals.
        $this->actingAs($this->person('production'))->get("/tasks/{$this->task->id}")->assertSee(__('ui.time.my_entries'));
        $this->actingAs($this->person('manager'))->get("/projects/{$this->project->key}?view=time")->assertSee(__('ui.time.by_person'));
        $this->actingAs($this->person('admin'))->get("/tasks/{$this->task->id}")->assertSee(__('ui.time.entries'));
        $this->actingAs($this->person('auditor'))->get("/projects/{$this->project->key}?view=time")->assertOk()->assertDontSee(__('ui.time.by_person'));
    }

    public function test_project_excel_has_people_only_for_leads(): void
    {
        $this->log('production', '1:30');
        $sheets = function (string $who) {
            $res = $this->actingAs($this->person($who))->get("/projects/{$this->project->key}/time.xlsx")->assertOk();
            $file = tempnam(sys_get_temp_dir(), 'x');
            file_put_contents($file, $res->streamedContent());

            return IOFactory::load($file)->getSheetNames();
        };
        $this->assertNotContains(__('ui.time.by_person'), $sheets('quality'));
        $this->assertContains(__('ui.time.by_person'), $sheets('manager'));
        $this->assertTrue(AuditLog::where('action', 'export.project_time')->exists());
        $this->actingAs($this->person('quality'))->get('/admin/time.xlsx')->assertForbidden();
        $this->actingAs($this->person('admin'))->get('/admin/time.xlsx')->assertOk();
    }

    public function test_departments_in_a_request_see_only_their_own_tasks_hours(): void
    {
        $process = Process::where('key', 'product-request')->first();
        $request = app(Requests::class)->submit($process, ['product' => 'X', 'kind' => 'Νέο', 'description' => 'd', 'annual_volume' => '1', 'sample_date' => '2027-01-01'], [], $this->person('sales'));
        app(Requests::class)->formTeam($request, ['rnd' => null, 'production' => null], $this->person('manager'));
        $rndTask = $request->tasks()->where('department_id', $this->department('rnd')->id)->firstOrFail();
        $prodTask = $request->tasks()->where('department_id', $this->department('production')->id)->firstOrFail();
        $this->log('manager', '3:15', null, $rndTask)->assertSessionHasNoErrors();
        $this->log('production', '0:40', null, $prodTask)->assertSessionHasNoErrors();

        $this->actingAs($this->person('production'))->get("/projects/{$request->key}?view=time")->assertOk()->assertSee('0:40')->assertDontSee('3:15')->assertDontSee($rndTask->title);
        $this->actingAs($this->person('manager'))->get("/projects/{$request->key}?view=time")->assertSee('3:15')->assertSee('0:40');
    }

    public function test_hours_stay_when_the_task_is_deleted(): void
    {
        $this->log('production', '1:00');
        $code = $this->task->code();
        $this->actingAs($this->person('manager'))->delete("/tasks/{$this->task->id}")->assertRedirect();

        $entry = TimeEntry::firstOrFail();
        $this->assertNull($entry->task_id);
        $this->assertSame($code, $entry->task_code);
        $this->actingAs($this->person('manager'))->get("/projects/{$this->project->key}?view=time")->assertSee($code)->assertSee(__('ui.time.deleted_task'));
    }

    public function test_admin_settings_and_dashboard(): void
    {
        $this->log('production', '1:30');
        $this->actingAs($this->person('admin'))->post('/admin/settings/time', ['enabled' => '1', 'lock_days' => '7', 'max_timer_hours' => '8'])->assertRedirect();
        $this->assertSame(7, setting('time.lock_days'));
        $this->assertTrue(AuditLog::where('action', 'settings.time_changed')->exists());
        $this->actingAs($this->person('admin'))->get('/admin')->assertOk()->assertSee('1:30');
    }
}

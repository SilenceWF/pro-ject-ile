<?php

namespace Tests\Feature;

use App\Console\Commands\DigestSend;
use App\Mail\DailyDigest;
use App\Models\Task;
use App\Services\Tasks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DigestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The tests below happen in this week, so the late task has to be late in it too, whatever day they run.
        Carbon::setTestNow(Carbon::parse('2026-12-02 06:00', 'UTC'));
        $this->installDemo();
        $project = $this->project(['rnd']);
        app(Tasks::class)->create($project, ['title' => 'Late one', 'due_date' => today_local()->subDays(2)->toDateString()], $this->person('manager'));
    }

    public function test_sends_once_a_working_day_after_the_set_time(): void
    {
        Mail::fake();
        $this->enableMail();
        Carbon::setTestNow(Carbon::parse('2026-12-02 06:00', 'UTC')); // 08:00 Athens, Wednesday

        $this->artisan('digest:send')->assertSuccessful();
        Mail::assertNothingSent();

        Carbon::setTestNow(Carbon::parse('2026-12-02 07:00', 'UTC')); // 09:00 Athens
        $this->artisan('digest:send')->assertSuccessful();
        $this->artisan('digest:send')->assertSuccessful();
        Mail::assertSent(DailyDigest::class, 1);
        Mail::assertSent(DailyDigest::class, fn (DailyDigest $m) => $m->hasTo('manager@helios-foods.example') && $m->digest['overdue']->first()->title === 'Late one');

        Carbon::setTestNow();
    }

    public function test_nothing_is_sent_while_mail_is_off_or_on_weekends(): void
    {
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-02 07:00', 'UTC'));
        $this->artisan('digest:send')->assertSuccessful();
        Mail::assertNothingSent();

        $this->enableMail();
        Carbon::setTestNow(Carbon::parse('2026-12-05 07:00', 'UTC')); // Saturday
        $this->artisan('digest:send')->assertSuccessful();
        Mail::assertNothingSent();
        Carbon::setTestNow();
    }

    public function test_digest_renders(): void
    {
        $this->enableMail();
        $html = (new DailyDigest($this->person('manager'), app(DigestSend::class)->digestFor($this->person('manager'))))->render();
        $this->assertStringContainsString('Late one', $html);
        $this->assertSame(1, Task::overdue()->count());
    }
}

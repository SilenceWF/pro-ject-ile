<?php

namespace Tests\Feature;

use App\Mail\TestMail;
use App\Models\Department;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\RequestUpdate;
use App\Notifications\TaskAssigned;
use App\Services\Tasks;
use App\Support\Logo;
use App\Support\MailBrand;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Emails carry the company's name and colours, the key facts, and say why the reader gets them. */
class EmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
    }

    private function render(TaskAssigned|RequestUpdate $n, object $to): array
    {
        $mail = $n->toMail($to);

        return [$mail->subject, (string) $mail->render()];
    }

    public function test_a_department_task_email_shows_the_facts_in_greek(): void
    {
        $project = $this->project(['production']);
        $task = app(Tasks::class)->create($project, ['title' => 'Παλετοποίηση', 'department_id' => $this->department('production')->id, 'due_date' => '2026-12-10'], $this->person('manager'));
        $to = $this->person('production');

        app()->setLocale('el');
        [$subject, $html] = $this->render(new TaskAssigned($task, $this->person('manager')), $to);

        $this->assertSame('Νέα εργασία: Παλετοποίηση ('.$task->code().')', $subject);
        foreach (['Helios Foods', 'ProJectIle', 'Παλετοποίηση', $task->code(), 'Test project', 'Πέμπτη 10/12/2026', 'Άνοιγμα εργασίας',
            'επειδή είστε μέλος του τμήματος', 'μην απαντάτε', route('tasks.show', $task)] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('pro-ject-ile', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
    }

    public function test_each_person_gets_the_email_in_their_language(): void
    {
        $production = $this->person('production');
        $production->forceFill(['locale' => 'en'])->save();
        $this->assertSame('en', $production->preferredLocale());
        $this->assertSame('el', $this->person('quality')->preferredLocale()); // no choice: the company default

        $this->enableMail();
        Notification::fake();
        app()->setLocale('en'); // the actor works in English
        $task = app(Tasks::class)->create($this->project(['production']), ['title' => 'Pallets', 'department_id' => $this->department('production')->id], $this->person('manager'));

        // Without a team mailbox every member is emailed, each in their own language.
        Notification::assertSentTo($production, TaskAssigned::class, fn ($n, $channels) => in_array('mail', $channels, true));
        Notification::assertSentOnDemandTimes(TaskAssigned::class, 0);
        $this->assertNotNull($task);
    }

    public function test_a_team_mailbox_gets_one_email_in_the_company_language(): void
    {
        Department::where('key', 'production')->update(['notify_email' => 'production@helios-foods.example']);
        $this->enableMail();
        Notification::fake();
        app()->setLocale('en');
        app(Tasks::class)->create($this->project(['production']), ['title' => 'Pallets', 'department_id' => $this->department('production')->id], $this->person('manager'));

        Notification::assertSentOnDemand(TaskAssigned::class, function ($n, $channels, $notifiable) {
            return $notifiable->routes['mail'] === 'production@helios-foods.example' && $n->locale === 'el';
        });
        Notification::assertSentTo($this->person('production'), TaskAssigned::class, fn ($n, $channels) => ! in_array('mail', $channels, true));

        app()->setLocale('el');
        [, $html] = $this->render(new TaskAssigned(Task::latest('id')->first(), $this->person('manager')), new AnonymousNotifiable);
        $this->assertStringContainsString('κοινό email του τμήματος', $html);
    }

    public function test_request_emails_say_why_the_reader_gets_them(): void
    {
        $this->actingAs($this->person('sales'))->post('/requests/product-request', ['data' => [
            'product' => 'Μπάρα', 'kind' => 'Νέο', 'description' => 'Μπάρα 40 g', 'annual_volume' => '100', 'sample_date' => '2027-01-15', 'priority' => 'Υψηλή',
        ]]);
        $project = Project::latest('id')->first();
        app()->setLocale('el');

        [$subject, $html] = $this->render(new RequestUpdate($project, 'submitted', $this->person('sales')), $this->person('manager'));
        $this->assertSame('Νέο αίτημα: Μπάρα ('.$project->key.')', $subject);
        $this->assertStringContainsString('συντονιστής της διαδικασίας', $html);
        $this->assertStringContainsString('Άνοιγμα αιτήματος', $html);

        [, $html] = $this->render(new RequestUpdate($project, 'received', $this->person('sales')), $this->person('sales'));
        $this->assertStringContainsString('επειδή κάνατε αυτό το αίτημα', $html);
    }

    public function test_the_logo_is_embedded_and_sent_inline_through_graph(): void
    {
        File::ensureDirectoryExists(Logo::dir());
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        File::put(Logo::dir().'/logo-test.png', $png);
        $settings = app(Settings::class);
        $settings->set('branding', array_merge((array) $settings->get('branding', []), ['logo' => 'logo-test.png']));
        $settings->flush();

        config(['mail.default' => 'graph', 'mail.from.address' => 'projects@helios-foods.example',
            'services.microsoft.client_id' => 'id', 'services.microsoft.client_secret' => 's', 'services.microsoft.tenant' => 't']);
        Cache::flush();
        Mail::purge('graph');
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok']),
            'graph.microsoft.com/*' => Http::response([], 202),
        ]);

        Mail::to('someone@example.com')->send(new TestMail($this->person('admin'), 'projects@helios-foods.example'));

        Http::assertSent(function (Request $r) {
            if (! str_contains($r->url(), 'sendMail')) {
                return false;
            }
            $att = $r['message']['attachments'][0] ?? [];

            return ($att['isInline'] ?? false) === true
                && str_contains($r['message']['body']['content'], 'cid:'.$att['contentId'])
                && str_starts_with($r['message']['subject'], 'Δοκιμαστικό email');
        });
        File::delete(Logo::dir().'/logo-test.png');
    }

    public function test_an_svg_logo_falls_back_to_the_company_name(): void
    {
        $settings = app(Settings::class);
        $settings->set('branding', array_merge((array) $settings->get('branding', []), ['logo' => 'logo.svg']));
        $settings->flush();

        $this->assertNull(app(MailBrand::class)->logoPath());
        $html = (new TestMail($this->person('admin'), 'x@example.com'))->render();
        $this->assertStringContainsString('Helios Foods', $html);
        $this->assertStringNotContainsString('cid:', $html);
    }

    public function test_user_without_a_language_uses_the_company_default(): void
    {
        $user = new User(['locale' => null]);
        $this->assertSame((string) setting('default_locale'), $user->preferredLocale());
    }
}

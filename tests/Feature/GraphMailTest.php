<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GraphMailTest extends TestCase
{
    private User $admin;

    private int $sendStatus = 202;

    private array $sendBody = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        $this->admin = $this->person('admin');
        config([
            'mail.default' => 'graph',
            'mail.from.address' => 'projects@helios-foods.example',
            'mail.from.name' => 'Projects',
            'services.microsoft.client_id' => 'client-id',
            'services.microsoft.client_secret' => 'secret',
            'services.microsoft.tenant' => 'tenant-id',
        ]);
        Cache::flush();
        Mail::purge('graph');
        // Registered once; tests change the reply through the properties.
        Http::fake([
            'login.microsoftonline.com/*' => fn () => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => fn () => Http::response($this->sendBody, $this->sendStatus),
        ]);
    }

    public function test_sends_through_graph_with_a_cached_token(): void
    {
        Mail::raw('Hello', fn ($m) => $m->to('someone@example.com', 'Someone')->subject('Subject one'));
        Mail::raw('Again', fn ($m) => $m->to('someone@example.com')->subject('Subject two'));

        Http::assertSentCount(3); // one token + two messages
        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.microsoft.com/v1.0/users/projects%40helios-foods.example/sendMail'
            && $r->hasHeader('Authorization', 'Bearer tok')
            && $r['message']['subject'] === 'Subject one'
            && $r['message']['toRecipients'][0]['emailAddress']['address'] === 'someone@example.com');
    }

    public function test_permission_problem_is_explained(): void
    {
        $this->sendStatus = 403;
        $this->sendBody = ['error' => ['code' => 'ErrorAccessDenied', 'message' => 'Access is denied.']];

        $this->actingAs($this->admin)->post('/admin/settings/mail/test')
            ->assertSessionHasErrors(['mail' => __('admin.mail.errors.access_denied', ['from' => 'projects@helios-foods.example'])]);
        $this->assertTrue(AuditLog::where('action', 'mail.test_failed')->exists());
    }

    public function test_cannot_switch_on_while_settings_are_missing(): void
    {
        config(['services.microsoft.tenant' => 'common']);
        $this->actingAs($this->admin)->post('/admin/settings/mail', ['enabled' => 1])->assertSessionHasErrors('mail');

        config(['services.microsoft.tenant' => 'tenant-id']);
        $this->actingAs($this->admin)->post('/admin/settings/mail', ['enabled' => 1])->assertSessionHasNoErrors();
        app(Settings::class)->flush();
        $this->assertTrue((bool) setting('mail.sending_enabled'));
    }
}

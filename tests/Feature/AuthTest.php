<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

class AuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->installDemo();
        config(['portal.local_auth' => true]);
    }

    public function test_local_login_and_logout(): void
    {
        $this->post('/login', ['email' => 'quality@helios-foods.example', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'quality@helios-foods.example', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticated();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertTrue(AuditLog::where('action', 'auth.login')->exists());
    }

    public function test_sso_matches_the_roster_by_email_then_by_microsoft_id(): void
    {
        config(['services.microsoft.client_id' => 'x']);
        $ms = (new SocialiteUser)->map(['id' => 'ms-123', 'email' => 'Quality@Helios-Foods.example', 'name' => 'Eleni']);
        $ms->user = ['userPrincipalName' => 'quality@helios-foods.example'];
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($ms);
        Socialite::shouldReceive('driver')->with('microsoft')->andReturn($driver);

        $this->get('/auth/microsoft/callback')->assertRedirect('/');
        $this->assertSame('ms-123', $this->person('quality')->microsoft_id);
    }

    public function test_sso_rejects_people_not_in_the_roster(): void
    {
        config(['services.microsoft.client_id' => 'x']);
        $ms = (new SocialiteUser)->map(['id' => 'ms-999', 'email' => 'stranger@helios-foods.example', 'name' => 'S']);
        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($ms);
        Socialite::shouldReceive('driver')->with('microsoft')->andReturn($driver);

        $this->get('/auth/microsoft/callback')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertTrue(AuditLog::where('action', 'auth.sso_rejected')->exists());
    }

    public function test_theme_and_language_are_remembered_on_the_account(): void
    {
        $user = $this->person('quality');
        $this->actingAs($user)->postJson('/theme', ['theme' => 'dark'])->assertOk();
        $this->actingAs($user)->post('/locale', ['locale' => 'en']);

        $user->refresh();
        $this->assertSame(['dark', 'en'], [$user->theme, $user->locale]);
        $this->actingAs($user)->get('/')->assertSee('pref = "dark"', false)->assertSee('My work');
        $this->actingAs($user)->postJson('/theme', ['theme' => 'neon'])->assertUnprocessable();
    }

    public function test_inactive_people_cannot_sign_in(): void
    {
        $this->person('quality')->update(['is_active' => false]);
        $this->post('/login', ['email' => 'quality@helios-foods.example', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HttpsTest extends TestCase
{
    use RefreshDatabase;

    public function test_http_is_left_alone_by_default(): void
    {
        $this->get('http://projects.test/login')->assertStatus(302)->assertRedirectContains('http://');
    }

    public function test_http_redirects_to_https_when_forced(): void
    {
        config(['app.force_https' => true]);

        $this->get('http://projects.test/login?x=1')->assertStatus(301)->assertRedirect('https://projects.test/login?x=1');
        $this->post('http://projects.test/login')->assertStatus(308);
        $this->get('http://projects.test/up')->assertOk();
    }

    public function test_https_requests_pass_through_when_forced(): void
    {
        config(['app.force_https' => true]);

        $this->get('https://projects.test/up')->assertOk();
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Tests\TestCase;

class PortalLandingAndAuthTest extends TestCase
{
    /**
     * Test the public landing page renders successfully with Inertia.
     */
    public function test_landing_page_can_be_rendered(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    /**
     * Test the login page renders successfully with Inertia.
     */
    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    /**
     * Test that an unauthenticated user visiting /dashboard is redirected to /login.
     */
    public function test_unauthenticated_user_redirected_to_login(): void
    {
        $response = $this->get('/dashboard');

        $response->assertRedirect('/login');
    }

    /**
     * Test that an authenticated employee can view the dashboard.
     */
    public function test_authenticated_employee_can_view_dashboard(): void
    {
        $user = User::first();

        if ($user) {
            $response = $this->actingAs($user)->get('/dashboard');
            $response->assertStatus(200);
        } else {
            $this->markTestSkipped('No user found in database.');
        }
    }
}

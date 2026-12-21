<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $response = $this->post('/login', [
            'email' => 'nonexistent@aitcovers.com',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::first();

        if ($user) {
            $response = $this->actingAs($user)->post('/logout');

            $this->assertGuest();
            $response->assertRedirect('/');
        } else {
            $this->markTestSkipped('No user found');
        }
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_register_pending_approval_and_are_not_logged_in(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'username' => 'testuser',
            'email' => 'test@example.com',
            'password' => 'abc',
            'password_confirmation' => 'abc',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $user = User::where('username', 'testuser')->firstOrFail();
        $this->assertSame('pending', $user->status);
        $this->assertSame('user', $user->role);
        $this->assertSame([], $user->permissions);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Pendaftaran berhasil. Akun Anda menunggu persetujuan administrator sebelum dapat digunakan.');
    }
}

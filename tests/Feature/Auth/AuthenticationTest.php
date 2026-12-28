<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200)
            ->assertSee('Akun yang baru didaftarkan hanya dapat digunakan setelah disetujui administrator.');
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_pending_users_cannot_authenticate_until_approved(): void
    {
        $user = User::factory()->create(['status' => 'pending']);

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ])
            ->assertSessionHasErrors([
                'username' => 'Pendaftaran Anda masih menunggu persetujuan administrator.',
            ]);

        $this->assertGuest();
    }

    public function test_pending_users_are_redirected_from_protected_pages(): void
    {
        $user = User::factory()->create(['status' => 'pending']);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors([
                'username' => 'Pendaftaran Anda masih menunggu persetujuan administrator.',
            ]);

        $this->assertGuest();
    }

    public function test_inactive_users_cannot_authenticate(): void
    {
        $user = User::factory()->create(['status' => 'inactive']);

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ])
            ->assertSessionHasErrors([
                'username' => 'Akun Anda tidak aktif. Hubungi administrator untuk bantuan.',
            ]);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}

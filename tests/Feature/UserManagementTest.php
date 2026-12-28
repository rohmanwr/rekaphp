<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_user_from_user_management(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->post(route('user.store'), [
            'name' => 'New User',
            'username' => 'newuser',
            'email' => 'newuser@example.com',
            'password' => 'abc',
            'password_confirmation' => 'abc',
            'role' => 'user',
        ]);

        $response->assertRedirect(route('user.index'));

        $user = User::where('username', 'newuser')->firstOrFail();
        $this->assertSame('New User', $user->name);
        $this->assertSame('user', $user->role);
        $this->assertSame('active', $user->status);
        $this->assertTrue(Hash::check('abc', $user->password));
    }

    public function test_admin_can_approve_pending_registration(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pendingUser = User::factory()->create([
            'role' => 'user',
            'status' => 'pending',
            'permissions' => [],
        ]);

        $this->actingAs($admin)
            ->get(route('user.index'))
            ->assertOk()
            ->assertSee('Menunggu Persetujuan')
            ->assertSee(route('user.approve', $pendingUser->id));

        $this->actingAs($admin)
            ->patch(route('user.approve', $pendingUser->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('active', $pendingUser->fresh()->status);
    }

    public function test_non_admin_cannot_approve_pending_registration(): void
    {
        $userManager = User::factory()->create([
            'role' => 'user',
            'permissions' => ['user_management'],
        ]);
        $pendingUser = User::factory()->create(['status' => 'pending']);

        $this->actingAs($userManager)
            ->patch(route('user.approve', $pendingUser->id))
            ->assertForbidden();

        $this->assertSame('pending', $pendingUser->fresh()->status);
    }
}

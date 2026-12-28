<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Barang;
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

    public function test_master_data_moves_to_another_admin_before_admin_is_demoted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $replacementAdmin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $barang = Barang::create([
            'kode_barang' => 'ADMIN-TRANSFER',
            'nama_barang' => 'Barang Transfer Admin',
            'harga_jual' => 100,
        ]);

        $this->patch(route('user.update-role', $admin->id), ['role' => 'user'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('user', $admin->fresh()->role);
        $this->assertDatabaseHas('barangs', [
            'id' => $barang->id,
            'user_id' => $replacementAdmin->id,
        ]);
        $this->actingAs($admin->fresh());
        $this->assertNotNull(Barang::find($barang->id));
    }

    public function test_last_admin_cannot_be_demoted_or_deleted(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->patch(route('user.update-role', $admin->id), ['role' => 'user'])
            ->assertSessionHas('error', 'Sistem harus memiliki minimal satu admin.');

        $this->delete(route('user.destroy', $admin->id))
            ->assertSessionHas('error', 'Admin terakhir tidak dapat dihapus.');

        $this->assertSame('admin', $admin->fresh()->role);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index()
    {
        $users = User::orderBy('name', 'asc')->get();
        return view('user.index', compact('users'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:users,username'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:3', 'confirmed'],
            'role' => ['required', 'in:admin,user'],
        ]);

        User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'status' => 'active',
        ]);

        return redirect()->route('user.index')->with('success', 'User baru berhasil ditambahkan.');
    }

    public function updateRole(Request $request, $id)
    {
        $request->validate([
            'role' => ['required', 'in:admin,user'],
        ]);

        $user = User::findOrFail($id);
        if (
            strtolower($user->role ?? '') === 'admin'
            && strtolower($request->role) !== 'admin'
        ) {
            $replacementAdmin = $this->replacementAdmin($user);
            if (!$replacementAdmin) {
                return redirect()->back()->with('error', 'Sistem harus memiliki minimal satu admin.');
            }
            $this->transferMasterData($user, $replacementAdmin);
        }

        $user->role = $request->role;
        $user->save();

        return redirect()->back()->with('success', 'Hak akses user ' . $user->name . ' berhasil diperbarui!');
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|max:255|unique:users,email,' . $user->id,
            'password' => 'nullable|min:5',
        ]);

        $user->name = $request->name;
        $user->email = $request->email;

        // Ambil data permissions dari checkbox toggle (jika tidak ada yang dicentang, bernilai array kosong)
        $user->permissions = $request->input('permissions', []);

        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);
        }

        $user->save();

        return redirect()->back()->with('success', 'Hak akses halaman dan data user ' . $user->name . ' berhasil diperbarui!');
    }

    public function toggleStatus($id)
    {
        $user = User::findOrFail($id);
        if (strtolower($user->status ?? '') === 'pending') {
            return redirect()->back()->with('error', 'Akun yang menunggu persetujuan harus disetujui terlebih dahulu.');
        }

        // Ubah status bolak-balik antara active dan inactive
        $user->status = (strtolower($user->status ?? 'active') === 'active') ? 'inactive' : 'active';
        $user->save();

        $statusText = $user->status === 'active' ? 'diaktifkan' : 'dinonaktifkan';
        return redirect()->back()->with('success', 'User ' . $user->name . ' berhasil ' . $statusText . '!');
    }

    public function approve($id)
    {
        abort_unless(strtolower(auth()->user()->role ?? '') === 'admin', 403);

        $user = User::findOrFail($id);
        if (strtolower($user->status ?? '') !== 'pending') {
            return redirect()->back()->with('error', 'Akun ini tidak sedang menunggu persetujuan.');
        }

        $user->update(['status' => 'active']);

        return redirect()->back()->with('success', 'Pendaftaran ' . $user->name . ' berhasil disetujui. Atur hak akses halamannya sesuai kebutuhan.');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);
        if (strtolower($user->role ?? '') === 'admin') {
            $replacementAdmin = $this->replacementAdmin($user);
            if (!$replacementAdmin) {
                return redirect()->back()->with('error', 'Admin terakhir tidak dapat dihapus.');
            }
            $this->transferMasterData($user, $replacementAdmin);
        }

        $userName = $user->name;
        $user->delete();

        return redirect()->back()->with('success', 'User ' . $userName . ' berhasil dihapus dari sistem!');
    }

    private function replacementAdmin(User $admin): ?User
    {
        return User::whereRaw('LOWER(role) = ?', ['admin'])
            ->where('id', '!=', $admin->id)
            ->orderBy('id')
            ->first();
    }

    private function transferMasterData(User $from, User $to): void
    {
        foreach (['barangs', 'tokos', 'devices', 'handphones'] as $tableName) {
            DB::table($tableName)
                ->where('user_id', $from->id)
                ->update(['user_id' => $to->id]);
        }
    }

    public function resetPassword($id)
    {
        $user = User::findOrFail($id);

        // Ubah password menjadi 12345 secara otomatis
        $user->password = Hash::make('12345');
        $user->save();

        return redirect()->back()->with('success', 'Password user ' . $user->name . ' berhasil direset menjadi: 12345');
    }
}

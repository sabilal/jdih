<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UnitKerja;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class UserController extends Controller
{
    /**
     * Helper untuk mencatat log aktivitas
     */
    private function logActivity($activity, $request): void
    {
        DB::table('activity_logs')->insert([
            'user_name'  => Auth::user()->name ?? 'System',
            'activity'   => $activity,
            'ip_address' => $request->ip(),
            'created_at' => Carbon::now('Asia/Jakarta'),
            'updated_at' => Carbon::now('Asia/Jakarta'),
        ]);
    }

    public function index(Request $request): View
    {
        $query = User::with('unitKerja'); // Eager loading untuk performa

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhereHas('unitKerja', function($u) use ($search) {
                      $u->where('nama', 'like', "%{$search}%");
                  });
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        $users = $query->latest()->paginate(10)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function create(): View
    {
        $unitKerja = UnitKerja::orderBy('nama', 'asc')->get();
        return view('admin.users.create', compact('unitKerja'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name'          => ['required', 'string', 'max:255'],
            'email'         => ['required', 'email', 'max:255', 'unique:users'],
            'password'      => ['required', 'string', 'min:6'],
            'role'          => ['required', 'in:superadmin,admin,operator,user'],
            'unit_kerja_id' => ['required_if:role,operator', 'nullable', 'exists:unit_kerja,id'],
        ]);

        $user = User::create([
            'name'          => $request->name,
            'email'         => $request->email,
            'password'      => Hash::make($request->password),
            'role'          => $request->role,
            'unit_kerja_id' => $request->role === 'operator' ? $request->unit_kerja_id : null,
            'is_active'     => 1,
        ]);

        $this->logActivity("Membuat User baru: {$user->name} sebagai {$user->role}", $request);

        return redirect()->route('admin.users.index')->with('success', 'User berhasil ditambahkan.');
    }

    public function edit(User $user): View
    {
        $unitKerja = UnitKerja::orderBy('nama', 'asc')->get();
        return view('admin.users.edit', compact('user', 'unitKerja'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'name'          => ['required', 'string', 'max:255'],
            'email'         => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password'      => ['nullable', 'string', 'min:6'],
            'role'          => ['required', 'in:superadmin,admin,operator,user'],
            'unit_kerja_id' => ['required_if:role,operator', 'nullable', 'exists:unit_kerja,id'],
        ]);

        $data = [
            'name'          => $request->name,
            'email'         => $request->email,
            'role'          => $request->role,
            'unit_kerja_id' => $request->role === 'operator' ? $request->unit_kerja_id : null,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        $this->logActivity("Memperbarui User: {$user->name}", $request);

        return redirect()->route('admin.users.index')->with('success', 'User berhasil diperbarui.');
    }

    public function toggleStatus(Request $request, $id): RedirectResponse
    {
        $user = User::findOrFail($id);

        if ($user->id == Auth::id()) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
        }

        $user->is_active = !$user->is_active;
        $user->save();

        $statusText = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';
        $this->logActivity("User {$user->name} {$statusText}", $request);

        return back()->with('success', "Akun user berhasil {$statusText}.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if (Auth::id() === $user->id) {
            return redirect()->route('admin.users.index')->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $userName = $user->name;
        $user->delete();

        $this->logActivity("Menghapus User: {$userName}", $request);

        return redirect()->route('admin.users.index')->with('success', 'User berhasil dihapus.');
    }
}
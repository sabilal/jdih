<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kamus; 
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Str;

class KamusController extends Controller
{
    /**
     * Helper untuk mencatat log aktivitas ke database
     */
    private function logActivity($activity, $request)
    {
        DB::table('activity_logs')->insert([
            'user_name'  => auth()->user()->name ?? 'System',
            'activity'   => $activity,
            'ip_address' => $request->ip(),
            'created_at' => Carbon::now('Asia/Jakarta'),
            'updated_at' => Carbon::now('Asia/Jakarta'),
        ]);
    }

    /**
     * Menampilkan daftar istilah kamus di halaman admin.
     */
    public function index(Request $request)
    {
        $query = Kamus::query();

        // Filter Pencarian
        if ($request->filled('q')) {
            $query->where('istilah', 'like', '%' . $request->q . '%');
        }

        $terms = $query->orderBy('istilah', 'asc')->paginate(10);

        return view('admin.kamus.index', compact('terms'));
    }

    /**
     * Menampilkan form tambah istilah.
     */
    public function create()
    {
        return view('admin.kamus.form');
    }

    /**
     * Menyimpan istilah baru ke database.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'istilah'      => 'required|string|max:255|unique:kamus,istilah',
            'bidang'       => 'nullable|string',
            'dasar_hukum'  => 'nullable|string|max:255',
            'definisi'     => 'required|string',
        ]);

        Kamus::create($validated);

        // CATAT LOG
        $this->logActivity("Menambah Istilah Hukum Baru: " . $request->istilah, $request);

        return redirect()->route('admin.kamus.index')
            ->with('success', 'Istilah hukum berhasil ditambahkan.');
    }

    /**
     * Menampilkan form edit istilah.
     */
    public function edit($id)
    {
        $term = Kamus::findOrFail($id);
        return view('admin.kamus.form', compact('term'));
    }

    /**
     * Memperbarui data istilah di database.
     */
    public function update(Request $request, $id)
    {
        $term = Kamus::findOrFail($id);

        $validated = $request->validate([
            'istilah'      => 'required|string|max:255|unique:kamus,istilah,' . $id,
            'bidang'       => 'nullable|string',
            'dasar_hukum'  => 'nullable|string|max:255',
            'definisi'     => 'required|string',
        ]);

        $oldTerm = $term->istilah;
        $term->update($validated);

        // CATAT LOG
        $this->logActivity("Memperbarui Istilah Hukum: $oldTerm menjadi " . $request->istilah, $request);

        return redirect()->route('admin.kamus.index')
            ->with('success', 'Istilah hukum berhasil diperbarui.');
    }

    /**
     * Menghapus istilah dari database.
     */
    public function destroy(Request $request, $id)
    {
        $term = Kamus::findOrFail($id);
        $istilah = $term->istilah;
        $term->delete();

        // CATAT LOG
        $this->logActivity("Menghapus Istilah Hukum: " . $istilah, $request);

        return redirect()->route('admin.kamus.index')
            ->with('success', 'Istilah hukum berhasil dihapus.');
    }
}
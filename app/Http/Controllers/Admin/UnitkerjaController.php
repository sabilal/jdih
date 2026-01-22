<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UnitKerja;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class UnitKerjaController extends Controller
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
     * List data + pencarian + pagination
     */
    public function index(Request $request)
    {
        $search = $request->input('search');

        $unitkerja = UnitKerja::when($search, function ($query) use ($search) {
                $query->where('nama', 'like', "%{$search}%");
            })
            ->orderBy('id', 'asc')
            ->paginate(10)
            ->appends(['search' => $search]);

        return view('admin.unitkerja.index', compact('unitkerja', 'search'));
    }

    /**
     * Form tambah
     */
    public function create()
    {
        return view('admin.unitkerja.create', [
            'unitkerja' => null
        ]);
    }

    /**
     * Simpan data
     */
    public function store(Request $request)
    {
        $request->validate([
            'nama'   => 'required|max:255',
            'jenis'  => 'required|in:0,1',
            'alamat' => 'nullable|max:255',
            'pic'    => 'nullable|max:255',
            'no_hp'  => 'nullable|max:40',
        ]);

        UnitKerja::create([
            'nama'   => $request->nama,
            'jenis'  => $request->jenis,
            'alamat' => $request->alamat,
            'pic'    => $request->pic,
            'no_hp'  => $request->no_hp,
        ]);

        // CATAT LOG
        $jenisLabel = $request->jenis == 0 ? 'Pusat' : 'Daerah';
        $this->logActivity("Menambah Unit Kerja Baru: " . $request->nama . " ($jenisLabel)", $request);

        return redirect()->route('admin.unitkerja.index')
            ->with('success', 'Unit Kerja berhasil dibuat.');
    }

    /**
     * Form edit
     */
    public function edit(UnitKerja $unitkerja)
    {
        return view('admin.unitkerja.edit', compact('unitkerja'));
    }

    /**
     * Update data
     */
    public function update(Request $request, UnitKerja $unitkerja)
    {
        $request->validate([
            'nama'   => 'required|max:255',
            'jenis'  => 'required|in:0,1',
            'alamat' => 'nullable|max:255',
            'pic'    => 'nullable|max:255',
            'no_hp'  => 'nullable|max:40',
        ]);

        $oldName = $unitkerja->nama;
        
        $unitkerja->update([
            'nama'   => $request->nama,
            'jenis'  => $request->jenis,
            'alamat' => $request->alamat,
            'pic'    => $request->pic,
            'no_hp'  => $request->no_hp,
        ]);

        // CATAT LOG
        $this->logActivity("Memperbarui Unit Kerja: $oldName menjadi " . $request->nama, $request);

        return redirect()->route('admin.unitkerja.index')
            ->with('success', 'Unit Kerja berhasil diperbarui.');
    }

    /**
     * Hapus data
     */
    public function destroy(Request $request, UnitKerja $unitkerja)
    {
        $nama = $unitkerja->nama;
        $unitkerja->delete();

        // CATAT LOG
        $this->logActivity("Menghapus Unit Kerja: " . $nama, $request);

        return redirect()->route('admin.unitkerja.index')
            ->with('success', 'Unit Kerja berhasil dihapus.');
    }
}
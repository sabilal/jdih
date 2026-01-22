<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Jenis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class JenisController extends Controller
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
     * Tampilkan daftar jenis dengan pagination
     */
    public function index(Request $request)
    {
        $query = Jenis::orderBy('nama');

        if ($search = $request->input('search')) {
            $query->where('nama', 'like', "%{$search}%");
        }

        $jenis = $query->paginate(10)->withQueryString();

        return view('admin.jenis.index', compact('jenis'));
    }

    /**
     * Tampilkan form buat jenis baru
     */
    public function create()
    {
        return view('admin.jenis.create');
    }

    /**
     * Simpan jenis baru
     */
    public function store(Request $request)
    {
        $request->validate([
            'nama'       => 'required|string|max:255',
            'deskripsi'  => 'nullable|string|max:255',
            'singkatan'  => 'nullable|string|max:255',
            'tipe'       => 'required|string|max:255',
            'sumber'     => 'required',
            'peraturan'  => 'required',
        ]);

        $data = $request->only('nama', 'deskripsi', 'singkatan', 'tipe', 'sumber', 'peraturan');
        $data['sumber'] = (bool) $data['sumber'];
        $data['peraturan'] = (bool) $data['peraturan'];

        Jenis::create($data);

        // CATAT LOG
        $this->logActivity("Menambah Jenis Dokumen Baru: " . $request->nama, $request);

        return redirect()->route('admin.jenis.index')
                         ->with('success', 'Jenis berhasil ditambahkan.');
    }

    /**
     * Tampilkan form edit jenis
     */
    public function edit(Jenis $jenisData)
    {
        // Kirim variabel sebagai $jenisData agar sesuai route parameter
        return view('admin.jenis.edit', compact('jenisData'));
    }

    /**
     * Update jenis
     */
    public function update(Request $request, Jenis $jenisData)
    {
        $request->validate([
            'nama'       => 'required|string|max:255',
            'deskripsi'  => 'nullable|string|max:255',
            'singkatan'  => 'nullable|string|max:255',
            'tipe'       => 'required|string|max:255',
            'sumber'     => 'required',
            'peraturan'  => 'required',
        ]);

        $oldName = $jenisData->nama;
        $data = $request->only('nama', 'deskripsi', 'singkatan', 'tipe', 'sumber', 'peraturan');
        $data['sumber'] = (bool) $data['sumber'];
        $data['peraturan'] = (bool) $data['peraturan'];

        $jenisData->update($data);

        // CATAT LOG
        $this->logActivity("Memperbarui Jenis Dokumen: $oldName menjadi " . $request->nama, $request);

        return redirect()->route('admin.jenis.index')
                         ->with('success', 'Jenis berhasil diperbarui.');
    }

    /**
     * Hapus jenis
     */
    public function destroy(Request $request, Jenis $jenisData)
    {
        $nama = $jenisData->nama;
        $jenisData->delete();

        // CATAT LOG
        $this->logActivity("Menghapus Jenis Dokumen: " . $nama, $request);

        return redirect()->route('admin.jenis.index')
                         ->with('success', 'Jenis berhasil dihapus.');
    }
}
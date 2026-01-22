<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kegiatan;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class KegiatanController extends Controller
{
    /**
     * Helper untuk mencatat log aktivitas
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
     * Menampilkan daftar kegiatan dengan Filter & Pencarian
     */
    public function index(Request $request)
    {
        // Mulai Query Builder
        $query = Kegiatan::query();

        // 1. Filter Pencarian (Search)
        if ($request->filled('q')) {
            $search = $request->q;
            $query->where(function($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                  ->orWhere('penanggung_jawab', 'like', "%{$search}%")
                  ->orWhere('lokasi', 'like', "%{$search}%");
            });
        }

        // 2. Filter Bulan
        if ($request->filled('bulan')) {
            $query->whereMonth('tanggal_mulai', $request->bulan);
        }

        // 3. Filter Tahun
        if ($request->filled('tahun') && $request->tahun != 'all') {
            $query->whereYear('tanggal_mulai', $request->tahun);
        }

        // 4. Filter Status
        if ($request->filled('status')) {
            $now = now();
            
            if ($request->status == 'upcoming') {
                // Akan Datang: Mulai > Sekarang
                $query->where('tanggal_mulai', '>', $now);
            } elseif ($request->status == 'finished') {
                // Selesai: Selesai < Sekarang
                $query->where('tanggal_selesai', '<', $now);
            } elseif ($request->status == 'active') {
                // Sedang Jalan: Mulai <= Sekarang DAN Selesai >= Sekarang
                $query->where('tanggal_mulai', '<=', $now)
                      ->where('tanggal_selesai', '>=', $now);
            }
        }

        // Ambil Data Kegiatan dengan Pagination
        $kegiatan = $query->latest('tanggal_mulai')->paginate(10);

        // Ambil Daftar Tahun yang Tersedia di Database (untuk Dropdown Filter)
        // Menggunakan raw query agar kompatibel dengan berbagai driver database
        $tahunTersedia = Kegiatan::selectRaw('YEAR(tanggal_mulai) as tahun')
            ->distinct()
            ->orderBy('tahun', 'desc')
            ->pluck('tahun');

        return view('admin.kegiatan.index', compact('kegiatan', 'tahunTersedia'));
    }

    public function create()
    {
        $kegiatanData = new Kegiatan(); 
        return view('admin.kegiatan.create', compact('kegiatanData'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'nama'             => 'required|max:255',
            'kategori'         => 'required',
            'warna'            => 'required|max:7',
            'tanggal_mulai'    => 'required|date',
            'tanggal_selesai'  => 'required|date|after_or_equal:tanggal_mulai',
            'metode'           => 'required',
            'status'           => 'required',
            // Field optional
            'lokasi'           => 'nullable|string',
            'penanggung_jawab' => 'nullable|string',
            'link_kegiatan'    => 'nullable|url',
            'link_risalah'     => 'nullable|url',
            'link_bahan_rapat' => 'nullable|url',
            'keterangan'       => 'nullable|string',
        ]);

        Kegiatan::create($request->all());
        
        $this->logActivity("Membuat Agenda Kegiatan: " . Str::limit($request->nama, 50), $request);

        return redirect()->route('admin.kegiatan.index')->with('success', 'Agenda berhasil disimpan.');
    }

    public function edit($id)
    {
        $kegiatanData = Kegiatan::findOrFail($id);
        return view('admin.kegiatan.edit', compact('kegiatanData'));
    }

    public function update(Request $request, $id)
    {
        $kegiatanData = Kegiatan::findOrFail($id);

        $request->validate([
            'nama'             => 'required|max:255',
            'kategori'         => 'required',
            'warna'            => 'required|max:7',
            'tanggal_mulai'    => 'required|date',
            'tanggal_selesai'  => 'required|date|after_or_equal:tanggal_mulai',
            'metode'           => 'required',
            'status'           => 'required',
            // Field optional
            'lokasi'           => 'nullable|string',
            'penanggung_jawab' => 'nullable|string',
            'link_kegiatan'    => 'nullable|url',
            'link_risalah'     => 'nullable|url',
            'link_bahan_rapat' => 'nullable|url',
            'keterangan'       => 'nullable|string',
        ]);

        $kegiatanData->update($request->all());

        $this->logActivity("Memperbarui Agenda Kegiatan: " . Str::limit($request->nama, 50), $request);

        return redirect()->route('admin.kegiatan.index')->with('success', 'Agenda berhasil diperbarui.');
    }

    public function destroy(Request $request, $id)
    {
        $kegiatan = Kegiatan::findOrFail($id);
        $nama = $kegiatan->nama;
        $kegiatan->delete();

        $this->logActivity("Menghapus Agenda Kegiatan: " . Str::limit($nama, 50), $request);

        return redirect()->route('admin.kegiatan.index')->with('success', 'Agenda berhasil dihapus.');
    }
}
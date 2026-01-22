<?php

namespace App\Http\Controllers;

use App\Models\Kerjasama;
use App\Models\SubKerjasama;
use App\Models\UnitKerja;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;

class KerjasamaPublicController extends Controller
{
    /**
     * Menampilkan daftar Kerjasama publik dengan filter dan data tahapan.
     */
    public function index(Request $request): View
    {
        // 1. Ambil input filter
        $search = $request->input('q'); // Sesuaikan dengan parameter 'q' agar seragam
        $unitKerjaFilter = $request->input('unit_kerja');
        $year = $request->input('tahun');

        /**
         * LOGIKA DEFAULT TAHUN:
         * Default ke tahun berjalan jika tidak ada filter aktif.
         */
        if (!$request->has('tahun') && !$request->has('q') && !$request->has('unit_kerja')) {
            $year = (string) Carbon::now()->year;
        }

        // 2. Query Utama dengan Eager Loading
        // Menggunakan scope ordered() yang kita buat di Model SubKerjasama
        $kerjasamaQuery = Kerjasama::with(['subKerjasama' => function($query) {
            $query->ordered(); 
        }, 'unitKerja']);
        
        // Filter Tahun (Berdasarkan tanggal_berlaku)
        if ($year && $year !== 'all') {
            $kerjasamaQuery->whereYear('tanggal_berlaku', $year);
        }

        // Filter Unit Kerja
        if ($unitKerjaFilter && $unitKerjaFilter !== 'all') {
            $kerjasamaQuery->whereHas('unitKerja', function($q) use ($unitKerjaFilter) {
                $q->where('nama', $unitKerjaFilter);
            });
        }

        // Filter Pencarian (Judul atau Nomor)
        if ($search) {
            $kerjasamaQuery->where(function($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                  ->orWhere('nomor', 'like', "%{$search}%");
            });
        }

        // Urutkan berdasarkan tanggal terbaru
        $kerjasamas = $kerjasamaQuery->orderBy('tanggal_berlaku', 'desc')->get();

        // 3. Data Pendukung Sidebar
        $availableYears = Kerjasama::selectRaw('YEAR(tanggal_berlaku) as year')
            ->whereNotNull('tanggal_berlaku')
            ->groupBy('year')
            ->orderBy('year', 'desc')
            ->pluck('year')
            ->toArray();

        // Ambil unit kerja (Hanya jenis 0/Pusat sesuai standar Prosun)
        $availableUnits = UnitKerja::orderBy('nama', 'asc')->get();

        // 4. Mapping data untuk Blade (Format Prosun/Advokasi)
        $programs = $kerjasamas->map(function($k) {
            $totalSub = $k->subKerjasama->count();
            $selesaiSub = $k->subKerjasama->where('status', 'Selesai')->count();

            // Tambahkan properti bantu untuk UI
            $k->pemohon = $k->unitKerja->nama ?? '—';
            $k->progress_count = $selesaiSub;
            $k->total_count = $totalSub;
            $k->statusBerlaku = $this->getStatusMasaBerlaku($k->tanggal_berakhir);
            
            $k->tglBerlaku = $k->tanggal_berlaku ? Carbon::parse($k->tanggal_berlaku)->format('d M Y') : '—';
            $k->tglBerakhir = $k->tanggal_berakhir ? Carbon::parse($k->tanggal_berakhir)->format('d M Y') : '—';

            // Mapping Tahapan/Kegiatan (Timeline) dengan proteksi dokumen
            $k->steps = $k->subKerjasama->map(function($s) {
                return (object)[
                    'id'            => $s->id,
                    'label'         => $s->judul,
                    'date'          => $s->tanggal ? Carbon::parse($s->tanggal)->format('d M Y') : '—',
                    'desc'          => $s->keterangan ?? '—',
                    'detail'        => $s->keterangan ?? '—',
                    'status'        => $s->status ?? 'Proses',
                    'is_public'     => (bool)$s->is_public,
                    'has_file'      => !empty($s->document_path),
                    // Gunakan route khusus untuk proteksi login
                    'doc_link'      => $s->document_path ? route('subkerjasama.document.view', $s->id) : null,
                ];
            });
            
            return $k;
        });

        return view('kerjasama', [ 
            'programs'       => $programs,
            'tahunTersedia'  => $availableYears, // Samakan penamaan variabel dengan controller lain
            'availableUnits' => $availableUnits,
            'year'           => $year,
        ]);
    }
    
    /**
     * Method Khusus Proteksi Dokumen Kerjasama
     */
    public function viewDocument($id)
    {
        $sub = SubKerjasama::findOrFail($id);

        // Jika dokumen PRIVATE dan belum login, arahkan ke login
        if (!$sub->is_public && !auth()->check()) {
            return redirect()->route('login')->with('error', 'Silakan login untuk mengakses dokumen internal.');
        }

        if (!$sub->document_path || !Storage::disk('public')->exists($sub->document_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        return response()->file(storage_path('app/public/' . $sub->document_path));
    }

    /**
     * Helper untuk status masa berlaku
     */
    protected function getStatusMasaBerlaku($tanggalBerakhir)
    {
        if (!$tanggalBerakhir) {
            return ['color' => 'blue', 'text' => 'Tanpa Batas'];
        }

        $berakhir = Carbon::parse($tanggalBerakhir);
        
        if ($berakhir->isPast()) {
            return ['color' => 'red', 'text' => 'Kadaluarsa'];
        }

        // Cek jika akan berakhir dalam 6 bulan
        if (now()->diffInMonths($berakhir, false) <= 6) {
            return ['color' => 'yellow', 'text' => 'Akan Berakhir'];
        }

        return ['color' => 'green', 'text' => 'Berlaku'];
    }
}
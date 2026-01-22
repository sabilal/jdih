<?php

namespace App\Http\Controllers;

use App\Models\Prosun;
use App\Models\SubProsun;
use App\Models\UnitKerja;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\View\View;

class ProsunPublicController extends Controller
{
    /**
     * Menampilkan daftar program untuk publik dengan urutan yang konsisten.
     */
    public function index(Request $request): View
    {
        // 1. Ambil input filter
        $search = $request->input('q');
        $unitKerjaFilter = $request->input('unit_kerja');
        $year = $request->input('tahun');

        /**
         * LOGIKA DEFAULT TAHUN:
         * Default ke tahun berjalan jika tidak ada filter pencarian/unit kerja.
         */
        if (!$request->has('tahun') && !$request->has('q') && !$request->has('unit_kerja')) {
            $year = (string) date('Y');
        }

        // 2. Query Utama dengan Eager Loading
        // Filter is_public ditambahkan agar data internal tidak bocor ke publik
        $prosunsQuery = Prosun::with(['subprosuns' => function($query) {
            $query->where('is_public', 1)->ordered(); 
        }, 'unitKerja']);

        // Filter berdasarkan Tahun
        if ($year !== null && $year !== '' && $year !== 'all') {
            $prosunsQuery->whereYear('target', $year);
        }

        // Filter berdasarkan Unit Kerja
        if ($unitKerjaFilter && $unitKerjaFilter !== 'all') {
            $prosunsQuery->whereHas('unitKerja', function($q) use ($unitKerjaFilter) {
                $q->where('nama', $unitKerjaFilter);
            });
        }

        // Filter Pencarian Judul
        if ($search) {
            $prosunsQuery->where('judul', 'like', "%{$search}%");
        }

        // Urutkan Induk Program berdasarkan target (Tua ke Muda)
        $prosuns = $prosunsQuery->orderBy('target', 'asc')->get();

        // 3. Mapping Data untuk Blade
        $programs = $prosuns->map(function($p) {
            $subsPublic = $p->subprosuns;
            $totalSub = $subsPublic->count();
            $selesaiSub = $subsPublic->where('status', 'Selesai')->count();
            
            // Konversi ke array namun hapus data anggaran untuk keamanan publik
            $programData = $p->toArray();
            unset($programData['anggaran']); // Menghapus anggaran dari array induk
            
            // Properti tambahan untuk UI
            $programData['tahap'] = $p->unitKerja->nama ?? 'Unit Tidak Diketahui';
            $programData['progress_count'] = $selesaiSub;
            $programData['total_count'] = $totalSub;
            
            // Mapping tahapan (steps) - Data anggaran di sini juga tidak disertakan
            $programData['steps'] = $subsPublic->map(function($s) {
                return [
                    'id'            => $s->id,
                    'label'         => $s->judul,
                    'date'          => $s->tanggal ? $s->tanggal->format('Y-m-d') : null,
                    'desc'          => $s->keterangan ?? '-',
                    'detail'        => $s->keterangan ?? '-',
                    'status'        => $s->status ?? 'Draft',
                    'document_path' => $s->document_path,
                    'is_public'     => (bool)$s->is_public,
                    'doc_link'      => $s->document_path ? route('subprosun.document.view', $s->id) : null,
                ];
            })->toArray();
            
            return $programData;
        });

        // 4. Data Sidebar & Dropdown
        $tahunTersedia = Prosun::selectRaw('YEAR(target) as tahun')
            ->whereNotNull('target')
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->toArray();

        $currentYear = (int) date('Y');
        if (!in_array($currentYear, $tahunTersedia)) {
            $tahunTersedia[] = (string) $currentYear;
            rsort($tahunTersedia);
        }

        $availableUnits = UnitKerja::where('jenis', 0)
            ->orderBy('nama', 'asc')
            ->get();

        // 5. Kirim ke View
        return view('prosun', [
            'programs'       => $programs,
            'tahunTersedia'  => $tahunTersedia,
            'availableUnits' => $availableUnits,
            'year'           => $year, 
            'currentYear'    => $currentYear
        ]);
    }
}
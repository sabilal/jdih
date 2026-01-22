<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Prosun;
use App\Models\SubProsun;
use App\Models\UnitKerja;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;

class ProsunController extends Controller
{
    /**
     * Helper untuk mencatat log aktivitas.
     */
    private function logActivity(string $activity, Request $request): void
    {
        // Tetap menggunakan DB table jika tidak ada model ActivityLog
        DB::table('activity_logs')->insert([
            'user_name'  => auth()->user()->name ?? 'System',
            'activity'   => $activity,
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * List Data + Filter + Statistik 
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->has('reset')) {
            return redirect()->route('admin.prosun.index');
        }

        $tahun = $request->get('tahun', date('Y'));
        $isAllYear = ($tahun === 'all');

        // 1. QUERY UTAMA
        // Perbaikan: orderBy menggunakan 'target' yang sekarang tipenya DATE
        $prosunQuery = Prosun::with(['unitKerja', 'subprosuns' => function($query) {
            $query->ordered(); 
        }])->orderBy('target', 'asc');

        // Filter Tahun
        if (!$isAllYear) {
            $prosunQuery->whereYear('target', $tahun);
        }

        // Filter Pencarian, Urgensi, & Unit Kerja
        $prosunQuery->when($request->search, function ($q, $search) {
            return $q->where('judul', 'like', "%{$search}%");
        })->when($request->urgensi, function ($q, $urgensi) {
            return $q->where('urgensi', $urgensi);
        })->when($request->unit_kerja_id, function ($q, $unitId) {
            return $q->where('unit_kerja_id', $unitId);
        });

        $prosun = $prosunQuery->paginate(10)->withQueryString();
        
        session(['prosun_last_list_url' => url()->full()]);

        // 2. STATISTIK
        // Optimasi: Ambil data statistik berdasarkan ID yang sedang tampil saja
        $currentIds = $prosun->pluck('id');
        $subProsunStatsData = SubProsun::whereIn('prosuns_id', $currentIds)->get();

        $totalProsun = $prosun->total();
        $totalKegiatan = $subProsunStatsData->count();
        $totalAnggaran = $subProsunStatsData->sum('anggaran');
        $prosunSelesai = $subProsunStatsData->where('status', 'Selesai')->count();

        $prosunStats = $subProsunStatsData->groupBy('prosuns_id')->map(function ($subs) {
            $total = $subs->count();
            $selesai = $subs->where('status', 'Selesai')->count();
            $anggaranTotal = $subs->sum('anggaran');
            $anggaranSelesai = $subs->where('status', 'Selesai')->sum('anggaran');

            return [
                'total' => $total,
                'selesai' => $selesai,
                'persen_selesai' => $total > 0 ? ($selesai / $total) * 100 : 0,
                'total_anggaran' => $anggaranTotal,
                'anggaran_selesai' => $anggaranSelesai,
                'persen_anggaran' => $anggaranTotal > 0 ? ($anggaranSelesai / $anggaranTotal) * 100 : 0,
            ];
        });

        $unitKerja = UnitKerja::where('jenis', 0)->orderBy('nama')->get();
        $tahunTersedia = Prosun::whereNotNull('target')
            ->selectRaw('YEAR(target) as tahun')
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->toArray();

        return view('admin.prosun.index', compact(
            'prosun', 'unitKerja', 'tahun', 'isAllYear',
            'totalProsun', 'totalKegiatan', 'totalAnggaran', 'prosunSelesai',
            'tahunTersedia', 'prosunStats'
        ));
    }

    public function create(): View
    {
        $unitKerja = UnitKerja::where('jenis', 0)->orderBy('nama')->get();
        return view('admin.prosun.create', compact('unitKerja'));
    }

    /**
     * Store - Sekarang otomatis mengisi timestamps
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'judul'         => 'required|string|max:255',
            'unit_kerja_id' => 'required|exists:unit_kerja,id',
            'urgensi'       => 'required|in:Prioritas 1,Prioritas 2,Izin Prinsip',
            'anggaran'      => 'nullable|numeric|min:0', // Tambah min:0
            'target'        => 'nullable|date',
            'keterangan'    => 'nullable|string',
        ]);
        
        // Laravel otomatis isi created_at & updated_at karena model sudah $timestamps = true
        $prosun = Prosun::create($validated);

        $this->logActivity("Tambah Prosun: " . Str::limit($prosun->judul, 50), $request);

        $redirectTo = $request->input('redirect_to', session('prosun_last_list_url', route('admin.prosun.index')));
        return redirect($redirectTo)->with('success', 'Data Prosun berhasil ditambahkan!');
    }

    public function show($id): View
    {
        $prosun = Prosun::with(['unitKerja', 'subprosuns' => function($query) {
            $query->ordered();
        }])->findOrFail($id);

        return view('admin.prosun.show', compact('prosun'));
    }

    public function edit($id): View
    {
        $prosun = Prosun::findOrFail($id);
        $unitKerja = UnitKerja::where('jenis', 0)->orderBy('nama')->get();
        return view('admin.prosun.edit', compact('prosun', 'unitKerja'));
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $validated = $request->validate([
            'judul'         => 'required|string|max:255',
            'unit_kerja_id' => 'required|exists:unit_kerja,id',
            'urgensi'       => 'required|in:Prioritas 1,Prioritas 2,Izin Prinsip,Tidak Dilanjutkan',
            'anggaran'      => 'nullable|numeric|min:0',
            'target'        => 'nullable|date',
            'keterangan'    => 'nullable|string',
        ]);

        $prosun = Prosun::findOrFail($id);
        $prosun->update($validated); // updated_at akan otomatis berubah

        $this->logActivity("Update Prosun: " . Str::limit($prosun->judul, 50), $request);

        $redirectTo = $request->input('redirect_to', session('prosun_last_list_url', route('admin.prosun.index')));
        return redirect($redirectTo)->with('success', 'Data Prosun berhasil diperbarui!');
    }

    public function destroy(Request $request, $id): RedirectResponse
    {
        $prosun = Prosun::findOrFail($id);
        $judul = $prosun->judul;
        
        DB::transaction(function () use ($prosun) {
            // Hapus file fisik subprosun (PDF/Doc) agar storage tidak penuh
            foreach ($prosun->subprosuns as $sub) {
                if ($sub->document_path && Storage::disk('public')->exists($sub->document_path)) {
                    Storage::disk('public')->delete($sub->document_path);
                }
            }
            // Hapus record anak (subprosun)
            $prosun->subprosuns()->delete();
            // Hapus record induk (prosun)
            $prosun->delete();
        });

        $this->logActivity("Hapus Prosun: " . Str::limit($judul, 50), $request);

        return redirect(session('prosun_last_list_url', route('admin.prosun.index')))
            ->with('success', 'Data Prosun berhasil dihapus!');
    }
}
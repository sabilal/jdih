<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Kerjasama;
use App\Models\SubKerjasama;
use App\Models\UnitKerja;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class KerjasamaController extends Controller
{
    /**
     * Helper untuk mencatat log aktivitas.
     */
    private function logActivity(string $activity, Request $request): void
    {
        DB::table('activity_logs')->insert([
            'user_name'  => auth()->user()->name ?? 'System',
            'activity'   => $activity,
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * List Data + Filter + Statistik (Dibatasi per Unit Kerja untuk Operator)
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->has('reset')) {
            return redirect()->route('admin.kerjasama.index');
        }

        $user = auth()->user();
        $tahun = $request->get('tahun', date('Y'));
        $isAllYear = ($tahun === 'all');

        // 1. QUERY UTAMA
        $query = Kerjasama::with(['unitKerja', 'subKerjasama' => function($q) {
            $q->ordered(); 
        }]);

        // --- FILTER OTOMATIS BERDASARKAN ROLE OPERATOR ---
        if ($user->role === 'operator') {
            $query->where('unit_kerja_id', $user->unit_kerja_id);
        }

        // Filter Tahun berdasarkan tanggal_berlaku
        if (!$isAllYear) {
            $query->whereYear('tanggal_berlaku', $tahun);
        }

        // Filter Pencarian, Unit Kerja (Jika Superadmin), dan Jenis
        $query->when($request->search, function ($q, $search) {
            return $q->where(function($sq) use ($search) {
                $sq->where('judul', 'like', "%{$search}%")
                   ->orWhere('nomor', 'like', "%{$search}%");
            });
        })->when($request->unit_kerja_id, function ($q, $unitId) use ($user) {
            // Jika admin/superadmin baru bisa filter unit lain, jika operator abaikan input ini
            if ($user->role !== 'operator') {
                return $q->where('unit_kerja_id', $unitId);
            }
        })->when($request->jenis, function ($q, $jenis) {
            return $q->where('jenis', $jenis);
        });

        $kerjasama = $query->orderBy('tanggal_berlaku', 'desc')->paginate(10)->withQueryString();
        
        session(['kerjasama_last_list_url' => url()->full()]);

        // 2. STATISTIK (Dashboard Mini) - Disesuaikan dengan Unit Kerja User
        $now = now();
        $statsQuery = Kerjasama::query();
        if ($user->role === 'operator') {
            $statsQuery->where('unit_kerja_id', $user->unit_kerja_id);
        }

        $totalKerjasama = $kerjasama->total();
        
        $totalBerlaku = (clone $statsQuery)->where('status', 'Berlaku')
            ->where(function($q) use ($now) {
                $q->whereNull('tanggal_berakhir')->orWhere('tanggal_berakhir', '>=', $now);
            })->count();

        $totalAkanBerakhir = (clone $statsQuery)->where('status', 'Berlaku')
            ->whereNotNull('tanggal_berakhir')
            ->whereBetween('tanggal_berakhir', [$now, $now->copy()->addMonths(6)])
            ->count();

        $totalTidakBerlaku = (clone $statsQuery)->where('status', 'Tidak Berlaku')
            ->orWhere(function($q) use ($now) {
                $q->whereNotNull('tanggal_berakhir')->where('tanggal_berakhir', '<', $now);
            })->count();

        // 3. DATA PENDUKUNG VIEW
        // Jika Operator, Unit Kerja pilihan hanya unitnya sendiri
        if ($user->role === 'operator') {
            $unitKerja = UnitKerja::where('id', $user->unit_kerja_id)->get();
        } else {
            $unitKerja = UnitKerja::orderBy('nama')->get();
        }

        $tahunTersedia = Kerjasama::whereNotNull('tanggal_berlaku')
            ->selectRaw('YEAR(tanggal_berlaku) as tahun')
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->toArray();

        return view('admin.kerjasama.index', compact(
            'kerjasama', 'unitKerja', 'tahun', 'isAllYear',
            'totalKerjasama', 'totalBerlaku', 'totalAkanBerakhir', 'totalTidakBerlaku',
            'tahunTersedia'
        ));
    }

    public function create(): View
    {
        $user = auth()->user();
        if ($user->role === 'operator') {
            $unitKerja = UnitKerja::where('id', $user->unit_kerja_id)->get();
        } else {
            $unitKerja = UnitKerja::orderBy('nama')->get();
        }
        return view('admin.kerjasama.create', compact('unitKerja'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'judul'            => 'required|string|max:555',
            'nomor'            => 'nullable|string|max:255',
            'unit_kerja_id'    => 'required|exists:unit_kerja,id',
            'pihak_luar'       => 'nullable|string|max:255',
            'jenis'            => 'required|string',
            'tanggal_berlaku'  => 'required|date',
            'tanggal_berakhir' => 'nullable|date',
            'keterangan'       => 'nullable|string',
            'status'           => 'required|in:Berlaku,Tidak Berlaku,Selesai',
            'dokumen'          => 'nullable|url|max:555',
        ]);

        // Proteksi tambahan: Operator tidak bisa mengisi unit_kerja_id orang lain
        if (auth()->user()->role === 'operator') {
            $validated['unit_kerja_id'] = auth()->user()->unit_kerja_id;
        }

        $item = Kerjasama::create($validated);
        
        $this->logActivity("Tambah Kerjasama: " . Str::limit($item->judul, 50), $request);

        $redirectTo = $request->input('redirect_to', session('kerjasama_last_list_url', route('admin.kerjasama.index')));
        return redirect($redirectTo)->with('success', 'Data Kerjasama berhasil ditambahkan.');
    }

    public function show($id): View
    {
        $kerjasama = Kerjasama::with(['unitKerja', 'subKerjasama' => function($q) {
            $q->ordered();
        }])->findOrFail($id);

        // Proteksi akses manual via URL
        if (auth()->user()->role === 'operator' && $kerjasama->unit_kerja_id !== auth()->user()->unit_kerja_id) {
            abort(403, 'Anda tidak memiliki akses ke data kerjasama ini.');
        }

        return view('admin.kerjasama.show', compact('kerjasama'));
    }

    public function edit(Kerjasama $kerjasama): View
    {
        // Proteksi akses manual via URL
        if (auth()->user()->role === 'operator' && $kerjasama->unit_kerja_id !== auth()->user()->unit_kerja_id) {
            abort(403, 'Anda tidak memiliki akses untuk mengedit data ini.');
        }

        $user = auth()->user();
        if ($user->role === 'operator') {
            $unitKerja = UnitKerja::where('id', $user->unit_kerja_id)->get();
        } else {
            $unitKerja = UnitKerja::orderBy('nama')->get();
        }

        return view('admin.kerjasama.edit', compact('unitKerja', 'kerjasama'));
    }

    public function update(Request $request, Kerjasama $kerjasama): RedirectResponse
    {
        // Proteksi update
        if (auth()->user()->role === 'operator' && $kerjasama->unit_kerja_id !== auth()->user()->unit_kerja_id) {
            abort(403);
        }

        $validated = $request->validate([
            'judul'            => 'required|string|max:555',
            'nomor'            => 'nullable|string|max:255',
            'unit_kerja_id'    => 'required|exists:unit_kerja,id',
            'pihak_luar'       => 'nullable|string|max:255',
            'jenis'            => 'required|string',
            'tanggal_berlaku'  => 'required|date',
            'tanggal_berakhir' => 'nullable|date',
            'keterangan'       => 'nullable|string',
            'status'           => 'required|in:Berlaku,Tidak Berlaku,Selesai',
            'dokumen'          => 'nullable|url|max:555',
        ]);

        if (auth()->user()->role === 'operator') {
            $validated['unit_kerja_id'] = auth()->user()->unit_kerja_id;
        }

        $kerjasama->update($validated);
        
        $this->logActivity("Update Kerjasama: " . Str::limit($kerjasama->judul, 50), $request);

        $redirectTo = $request->input('redirect_to', session('kerjasama_last_list_url', route('admin.kerjasama.index')));
        return redirect($redirectTo)->with('success', 'Data Kerjasama berhasil diperbarui.');
    }

    public function destroy(Request $request, Kerjasama $kerjasama): RedirectResponse
    {
        if (auth()->user()->role === 'operator' && $kerjasama->unit_kerja_id !== auth()->user()->unit_kerja_id) {
            abort(403);
        }

        $judul = $kerjasama->judul;
        
        DB::transaction(function () use ($kerjasama) {
            foreach ($kerjasama->subKerjasama as $sub) {
                if ($sub->document_path) {
                    Storage::disk('public')->delete($sub->document_path);
                }
            }
            $kerjasama->subKerjasama()->delete();
            $kerjasama->delete();
        });

        $this->logActivity("Hapus Kerjasama: " . Str::limit($judul, 50), $request);
        
        return redirect(session('kerjasama_last_list_url', route('admin.kerjasama.index')))
            ->with('success', 'Data kerjasama berhasil dihapus.');
    }
}
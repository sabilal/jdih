<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Peraturan;
use App\Models\Jenis;
use App\Models\Category; 
use App\Models\Pasal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB; 
use Illuminate\Support\Facades\Validator; 
use Illuminate\Support\Facades\Storage;

class PeraturanController extends Controller
{
    /**
     * FILTER UTAMA: Hanya Peraturan Perundang-undangan
     */
    private function applyPeraturanOnlyFilter($query)
    {
        return $query->where('tipe_dokumen', 'peraturan perundang-undangan');
    }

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
     * Tampilkan daftar peraturan (Urutan: Tanggal Penetapan Terbaru)
     */
    public function index(Request $request)
    {
        $baseQuery = Peraturan::query();
        $this->applyPeraturanOnlyFilter($baseQuery); 

        $search = $request->get('search'); 

        $filterLogic = function ($query) use ($request, $search) {
            if ($search && !$request->get('filter_by_search_only')) { 
                $query->where(function($q) use ($search) {
                    $q->where('judul', 'like', "%{$search}%")
                      ->orWhere('nomor_peraturan', 'like', "%{$search}%");
                });
            }

            $tahun = $request->get('tahun');
            if ($tahun && $tahun !== 'all') { 
                $query->whereYear('tanggal_penetapan', $tahun);
            }

            if ($jenisId = $request->get('jenis_id')) {
                $query->where('jenis_id', $jenisId);
            }

            if ($status = $request->get('status')) {
                $statusNormalized = strtolower($status); 
                if ($statusNormalized !== 'evaluasi') {
                    $query->where('status', $statusNormalized);
                }
            }
        };
        
        if ($search) {
            $query = Peraturan::query();
            $this->applyPeraturanOnlyFilter($query);

            $query->select('*')
                ->selectRaw("CASE WHEN judul LIKE ? THEN 1 ELSE 0 END as is_title_match", ["%$search%"])
                ->where(function ($q) use ($search) {
                    $q->where('judul', 'like', "%$search%")
                      ->orWhere('nomor_peraturan', 'like', "%$search%");
                })
                ->orWhereHas('pasals', function ($q) use ($search) {
                    $q->where('isi', 'like', "%$search%");
                });

            $query->with(['pasals' => function ($q) use ($search) {
                $q->where('isi', 'like', "%$search%");
            }]);
            
            $filterLogic($query);
            
            // URUTAN: Prioritas kecocokan judul, lalu Tanggal Penetapan Termuda
            $query->orderBy('is_title_match', 'desc')
                  ->orderBy('tanggal_penetapan', 'desc');

        } else {
            $query = clone $baseQuery;
            $filterLogic($query);
            
            // URUTAN: Tanggal Penetapan Termuda ke Tertua
            $query->orderBy('tanggal_penetapan', 'desc');
            $query->with(['pasals']); 
        }
        
        $peraturans = $query
            ->with(['jenis', 'terkaitMengubah', 'terkaitMencabut']) 
            ->paginate(10)
            ->withQueryString();

        // Statistik Dashboard
        $total = (clone $baseQuery)->tap($filterLogic)->count();
        $berlaku = (clone $baseQuery)->tap($filterLogic)->where('status', 'berlaku')->count();
        $tidakBerlaku = (clone $baseQuery)->tap($filterLogic)->where('status', '!=', 'berlaku')->count();
        $evaluasi = (clone $baseQuery)->tap($filterLogic)
            ->where('status', 'berlaku')
            ->where('tanggal_penetapan', '<=', Carbon::now()->subYears(5)->toDateString())
            ->count();
        
        $jenisPeraturans = Jenis::where('peraturan', 1)->orderBy('nama')->get();
        
        $tahunTersedia = Peraturan::query()
            ->selectRaw('YEAR(tanggal_penetapan) as tahun')
            ->where('tipe_dokumen', 'peraturan perundang-undangan')
            ->whereNotNull('tanggal_penetapan')
            ->groupBy('tahun')
            ->orderBy('tahun', 'desc')
            ->pluck('tahun');

        return view('admin.peraturan.index', compact('peraturans', 'total', 'berlaku', 'tidakBerlaku', 'evaluasi', 'jenisPeraturans', 'tahunTersedia'));
    }

    /**
     * Manajemen Pasal (AJAX)
     */
    public function loadPasals(Peraturan $peraturan)
    {
        $peraturan->load('pasals'); 
        return view('admin.peraturan.pasal-row', compact('peraturan'));
    }

    public function storePasal(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'dokumen_hukum_id' => 'required|exists:dokumen_hukum,id',
            'nomor' => 'required|string|max:100',
            'isi' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Validasi Gagal.', 'errors' => $validator->errors()], 422);
        }

        try {
            // --- PROTEKSI XSS PADA ISI PASAL ---
            $allowed_tags = '<p><a><b><i><u><ul><li><ol><br><strong><em>';
            $clean_data = $validator->validated();
            $clean_data['isi'] = strip_tags($clean_data['isi'], $allowed_tags);

            Pasal::create($clean_data);
            $this->logActivity("Menambah Pasal baru pada ID Dokumen: " . $request->dokumen_hukum_id, $request);
            return response()->json(['message' => 'Pasal berhasil ditambahkan.'], 201);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Terjadi kesalahan.', 'error' => $e->getMessage()], 500);
        }
    }

    public function updatePasal(Request $request, string $id)
    {
        $validator = Validator::make($request->all(), [
            'nomor' => 'required|string|max:100',
            'isi' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'Validasi Gagal.', 'errors' => $validator->errors()], 422);
        }

        try {
            $pasal = Pasal::findOrFail($id);
            
            // --- PROTEKSI XSS PADA ISI PASAL ---
            $allowed_tags = '<p><a><b><i><u><ul><li><ol><br><strong><em>';
            $clean_data = $validator->validated();
            $clean_data['isi'] = strip_tags($clean_data['isi'], $allowed_tags);

            $pasal->update($clean_data);
            $this->logActivity("Memperbarui Pasal ID: " . $id, $request);
            return response()->json(['message' => 'Pasal berhasil diperbarui.'], 200);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Terjadi kesalahan.', 'error' => $e->getMessage()], 500);
        }
    }

    public function destroyPasal(Request $request, string $id)
    {
        try {
            $pasal = Pasal::findOrFail($id);
            $pasal->delete();
            $this->logActivity("Menghapus Pasal ID: " . $id, $request);
            return response()->json(['message' => 'Pasal berhasil dihapus.'], 200);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Terjadi kesalahan.'], 500);
        }
    }

    public function create()
    {
        $jenis = Jenis::where('peraturan', 1)->orderBy('nama')->get();
        $categories = Category::orderBy('name')->get();
        return view('admin.peraturan.form', compact('jenis', 'categories'));
    }

    public function edit($id)
    {
        $peraturan = Peraturan::with(['targetMencabut', 'targetMengubah', 'jenis', 'pasals'])->findOrFail($id);
        $jenis = Jenis::where('peraturan', 1)->orderBy('nama')->get();
        $categories = Category::orderBy('name')->get();
        return view('admin.peraturan.form', compact('peraturan', 'jenis', 'categories'));
    }

    public function store(Request $request)
    {
        $validated = $this->validateData($request);
        $data = $validated;
        
        // --- PROTEKSI XSS (Input Sanitization) ---
        $allowed_tags = '<p><a><b><i><u><ul><li><ol><table><tr><td><th><thead><tbody><br><strong><em><h1><h2><h3><h4><h5><h6>';
        if (!empty($data['deskripsi'])) {
            $data['deskripsi'] = strip_tags($data['deskripsi'], $allowed_tags);
        }
        if (!empty($data['keterangan'])) {
            $data['keterangan'] = strip_tags($data['keterangan'], $allowed_tags);
        }

        $data['slug'] = Str::slug($request->judul, '-');
        $data['status'] = $request->status ?? 'berlaku';

        if ($request->lampiran_mode === 'file' && $request->hasFile('lampiran_1_file')) {
            $data['lampiran_1'] = $request->file('lampiran_1_file')->store('lampiran', 'public');
        } elseif ($request->lampiran_mode === 'link') {
            $data['lampiran_1'] = $request->lampiran_1_link;
        }

        DB::transaction(function () use ($request, $data) {
            $peraturan = Peraturan::create($data);
            $this->syncRelasi($request, $peraturan);
            $this->updateTargetStatus($request);
            $this->logActivity("Menambah Peraturan Baru: " . Str::limit($data['judul'], 50), $request);
        });

        return redirect()->to($request->input('_previous_url', route('admin.peraturan.index')))
            ->with('success', 'Peraturan berhasil ditambahkan');
    }

    public function update(Request $request, $id)
    {
        $validated = $this->validateData($request);
        $data = $validated;
        
        // --- PROTEKSI XSS (Input Sanitization) ---
        $allowed_tags = '<p><a><b><i><u><ul><li><ol><table><tr><td><th><thead><tbody><br><strong><em><h1><h2><h3><h4><h5><h6>';
        if (!empty($data['deskripsi'])) {
            $data['deskripsi'] = strip_tags($data['deskripsi'], $allowed_tags);
        }
        if (!empty($data['keterangan'])) {
            $data['keterangan'] = strip_tags($data['keterangan'], $allowed_tags);
        }

        $data['slug'] = Str::slug($request->judul, '-');
        $peraturan = Peraturan::findOrFail($id);

        if ($request->lampiran_mode === 'file' && $request->hasFile('lampiran_1_file')) {
            if ($peraturan->lampiran_1 && Storage::disk('public')->exists($peraturan->lampiran_1)) {
                Storage::disk('public')->delete($peraturan->lampiran_1);
            }
            $data['lampiran_1'] = $request->file('lampiran_1_file')->store('lampiran', 'public');
        } elseif ($request->lampiran_mode === 'link') {
            $data['lampiran_1'] = $request->lampiran_1_link;
        }

        $oldTargetMencabutIds = $peraturan->getRelasiTargetIds('mencabut');

        DB::transaction(function () use ($request, $peraturan, $data, $oldTargetMencabutIds) {
            $peraturan->update($data);
            $this->syncRelasi($request, $peraturan);
            $this->revertOldTargetStatus($oldTargetMencabutIds, $peraturan->getRelasiTargetIds('mencabut'));
            $this->updateTargetStatus($request);
            $this->logActivity("Memperbarui Peraturan: " . Str::limit($data['judul'], 50), $request);
        });

        return redirect()->to($request->input('_previous_url', route('admin.peraturan.index')))
            ->with('success', 'Peraturan berhasil diperbarui');
    }

    public function destroy(Request $request, $id)
    {
        $peraturan = Peraturan::findOrFail($id);
        $revokedIds = $peraturan->getRelasiTargetIds('mencabut');
        $judulDihapus = $peraturan->judul;

        DB::transaction(function () use ($peraturan, $revokedIds, $request, $judulDihapus) {
            if ($peraturan->lampiran_1 && Storage::disk('public')->exists($peraturan->lampiran_1)) {
                Storage::disk('public')->delete($peraturan->lampiran_1);
            }

            DB::table('peraturan_relasi')->where('peraturan_id', $peraturan->id)->delete();
            if (!empty($revokedIds)) {
                $this->revertOldTargetStatus($revokedIds, []);
            }
            $peraturan->delete();
            $this->logActivity("Menghapus Peraturan: " . Str::limit($judulDihapus, 50), $request);
        });

        return redirect()->route('admin.peraturan.index')->with('success', 'Peraturan berhasil dihapus');
    }

    public function search(Request $request)
    {
        $query = $request->get('q', '');
        $excludeIds = $request->get('exclude', '');
        if (strlen($query) < 3) return response()->json([]);

        $excludeArray = array_filter(explode(',', $excludeIds), 'is_numeric');
        
        $results = Peraturan::select('dokumen_hukum.id', 'judul', 'nomor_peraturan')
            ->join('jenis', 'dokumen_hukum.jenis_id', '=', 'jenis.id')
            ->addSelect(DB::raw('jenis.nama as jenis_nama, YEAR(dokumen_hukum.tanggal_penetapan) as tahun'))
            ->where('tipe_dokumen', 'peraturan perundang-undangan')
            ->where(function ($q) use ($query) {
                $q->where('judul', 'like', "%$query%")->orWhere('nomor_peraturan', 'like', "%$query%");
            })
            ->when(!empty($excludeArray), fn($q) => $q->whereNotIn('dokumen_hukum.id', $excludeArray))
            ->limit(20)->get();

        return response()->json($results);
    }

    protected function validateData(Request $request)
    {
        return $request->validate([
            'tipe_dokumen'         => 'required|string',
            'judul'                => 'required|string',
            'nomor_peraturan'      => 'nullable|string',
            'jenis_id'             => 'required|exists:jenis,id',
            'status'               => 'nullable|string', 
            'tanggal_penetapan'    => 'nullable|date',
            'tanggal_pengundangan' => 'nullable|date',
            'sumber'               => 'nullable|string',
            'teu'                  => 'nullable|string',
            'category_id'          => 'nullable|exists:categories,id',
            'nomor_panggil'        => 'nullable|string',
            'singkatan'            => 'nullable|string',
            'cetakan'              => 'nullable|string',
            'penerbit'             => 'nullable|string',
            'deskripsi'            => 'nullable|string',
            'subjek'               => 'nullable|string',
            'isbn'                 => 'nullable|string',
            'bahasa'               => 'nullable|string',
            'lokasi'               => 'nullable|string',
            'bidang_hukum'         => 'nullable|string',
            'nomor_induk_buku'     => 'nullable|string',
            'lampiran_1_file'      => 'nullable|file|mimes:pdf,docx,xlsx|max:10240',
            'lampiran_1_link'      => 'nullable|string',
            'lampiran_mode'        => 'nullable|string',
            'lampiran_2'           => 'nullable|string',
            'keterangan'           => 'nullable|string',
            'target_mencabut_ids'  => 'nullable|string', 
            'target_mengubah_ids'  => 'nullable|string',
        ]);
    }

    private function syncRelasi(Request $request, Peraturan $peraturan)
    {
        $mencabutIds = array_filter(explode(',', $request->input('target_mencabut_ids', '')), 'is_numeric');
        $mengubahIds = array_filter(explode(',', $request->input('target_mengubah_ids', '')), 'is_numeric');

        DB::table('peraturan_relasi')->where('peraturan_id', $peraturan->id)->delete();
        $newRelations = [];
        $now = Carbon::now('Asia/Jakarta');
        $tanggalRelasi = $peraturan->tanggal_penetapan ?? $now->format('Y-m-d'); 
        
        foreach ($mencabutIds as $targetId) {
            $newRelations[] = [
                'peraturan_id' => $peraturan->id, 'target_id' => $targetId, 'keterangan' => 'mencabut',           
                'status' => 'dicabut', 'tanggal' => $tanggalRelasi, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        foreach ($mengubahIds as $targetId) {
            $newRelations[] = [
                'peraturan_id' => $peraturan->id, 'target_id' => $targetId, 'keterangan' => 'mengubah',           
                'status' => 'diubah', 'tanggal' => $tanggalRelasi, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        
        if (!empty($newRelations)) {
            DB::table('peraturan_relasi')->insert($newRelations);
        }
    }

    private function revertOldTargetStatus(array $oldTargetIds, array $newTargetIds)
    {
        $idsRemoved = array_diff($oldTargetIds, $newTargetIds);
        if (!empty($idsRemoved)) {
            $currentlyRevokedElsewhere = DB::table('peraturan_relasi')
                ->where('keterangan', 'mencabut')
                ->whereIn('target_id', $idsRemoved)
                ->pluck('target_id')
                ->toArray();

            $idsToRevert = array_diff($idsRemoved, $currentlyRevokedElsewhere);
            if (!empty($idsToRevert)) {
                Peraturan::whereIn('id', $idsToRevert)->update([
                    'status' => 'berlaku',
                    'updated_at' => Carbon::now('Asia/Jakarta')
                ]); 
            }
        }
    }

    private function updateTargetStatus(Request $request)
    {
        $mencabutIds = array_filter(explode(',', $request->input('target_mencabut_ids', '')), 'is_numeric');
        if (!empty($mencabutIds)) {
            Peraturan::whereIn('id', $mencabutIds)->update([
                'status' => 'tidak berlaku',
                'updated_at' => Carbon::now('Asia/Jakarta')
            ]); 
        }
    }

    /**
     * Menampilkan detail peraturan berdasarkan slug (User side)
     * Mencatat view count
     */
    public function show($slug)
    {
        $peraturan = Peraturan::where('slug', $slug)
            ->where('tipe_dokumen', 'peraturan perundang-undangan')
            ->with(['jenis', 'pasals', 'terkaitMengubah', 'terkaitMencabut'])
            ->firstOrFail();

        // Tambah view count
        $peraturan->increment('view_count');

        return view('user.peraturan.show', compact('peraturan'));
    }

    /**
     * Mencatat download count dan mengirim file
     */
    public function download($id)
    {
        $peraturan = Peraturan::findOrFail($id);

        // Tambah download count
        $peraturan->increment('download_count');

        $path = $peraturan->lampiran_1;

        if (empty($path)) {
            return back()->with('error', 'File tidak tersedia.');
        }

        // Link external
        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return redirect()->away($path);
        }

        // File local storage
        if (Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->download($path);
        }

        return back()->with('error', 'File tidak ditemukan.');
    }
}
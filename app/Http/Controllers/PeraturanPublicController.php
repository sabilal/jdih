<?php

namespace App\Http\Controllers;

use App\Models\Peraturan;
use App\Models\Jenis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class PeraturanPublicController extends Controller
{
    /**
     * Tampilkan daftar peraturan (Halaman Index)
     */
    public function index(Request $request)
    {
        $searchQuery = $request->get('q');
        $jenisFilter = $request->get('jenis');
        $tahunFilter = $request->get('tahun');
        
        // Konstanta Tipe Dokumen untuk halaman ini
        $tipeDokumenWajib = 'Peraturan Perundang-undangan';

        // --- LOGIKA PENGUNCI SESSION ---
        if ($request->hasAny(['q', 'jenis', 'tahun']) || $request->url() == route('peraturan')) {
            $request->session()->put('last_search_url', $request->fullUrl());
            $request->session()->save();
        }

        $query = Peraturan::query();

        // 1. FILTER WAJIB: TIPE DOKUMEN
        $query->where('tipe_dokumen', $tipeDokumenWajib);

        // 2. FILTER JENIS (Dari Dropdown)
        if ($jenisFilter) {
            $query->where('jenis_id', $jenisFilter);
        }

        // 3. FILTER TAHUN (Dari Dropdown)
        if ($tahunFilter) {
            $query->whereYear('tanggal_penetapan', $tahunFilter);
        }

        // --- LOG SEARCH ---
        if ($searchQuery && strlen($searchQuery) > 2) {
            try {
                DB::table('search_logs')->insert([
                    'keyword'    => $searchQuery,
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => Carbon::now('Asia/Jakarta'),
                    'updated_at' => Carbon::now('Asia/Jakarta'),
                ]);
            } catch (\Exception $e) {}
        }

        // Eager Load
        $query->with(['jenis', 'mencabut', 'diubah', 'mencabut_oleh', 'mengubah_oleh']);

        // Logika Pencarian Full-Text
        if ($searchQuery) {
            $query->select('dokumen_hukum.*');
            $query->where(function ($q) use ($searchQuery) {
                $q->whereRaw("MATCH(judul, nomor_peraturan) AGAINST(? IN NATURAL LANGUAGE MODE)", [$searchQuery])
                  ->orWhereHas('pasals', function ($p) use ($searchQuery) {
                      $p->whereRaw("MATCH(isi) AGAINST(? IN NATURAL LANGUAGE MODE)", [$searchQuery]);
                  });
            });
            $query->selectRaw("MATCH(judul, nomor_peraturan) AGAINST(?) as relevance", [$searchQuery])
                  ->orderBy('relevance', 'desc');
            $query->with(['pasals' => function ($q) use ($searchQuery) {
                $q->whereRaw("MATCH(isi) AGAINST(? IN NATURAL LANGUAGE MODE)", [$searchQuery])
                  ->orderBy('id', 'asc');
            }]);
        } else {
            $query->orderBy('tanggal_penetapan', 'desc');
            $query->with(['pasals' => function ($q) {
                $q->orderBy('id', 'asc');
            }]); 
        }

        $peraturan = $query->paginate(9)->withQueryString();

        // Highlighting
        if ($searchQuery) {
            $peraturan->getCollection()->transform(function ($item) use ($searchQuery) {
                $item->judul_highlighted = $this->highlightWords($item->judul, $searchQuery);
                $item->pasals->transform(function ($pasal) use ($searchQuery) {
                    $pasal->isi_highlighted = $this->highlightWords($pasal->isi, $searchQuery);
                    return $pasal;
                });
                return $item;
            });
        }

        // =========================================================================
        // DATA PENDUKUNG FILTER (DINAMIS & STRICT)
        // =========================================================================

        // 1. AMBIL JENIS YANG HANYA ADA DI TIPE "PERATURAN PERUNDANG-UNDANGAN"
        // Cara: Cari semua jenis_id yang dipakai di tabel peraturan dengan tipe tersebut
        $usedJenisIds = Peraturan::where('tipe_dokumen', $tipeDokumenWajib)
            ->distinct()
            ->pluck('jenis_id'); // Mengambil array ID jenis

        // Ambil data Jenis berdasarkan ID yang ditemukan
        $jenis_peraturan = Jenis::whereIn('id', $usedJenisIds)
            ->orderBy('nama', 'asc')
            ->get();

        // 2. AMBIL TAHUN YANG HANYA ADA DI TIPE "PERATURAN PERUNDANG-UNDANGAN"
        // Tahun monografi/artikel tidak akan masuk
        $available_years = Peraturan::selectRaw('YEAR(tanggal_penetapan) as year')
            ->where('tipe_dokumen', $tipeDokumenWajib)
            ->whereNotNull('tanggal_penetapan')
            ->distinct()
            ->orderBy('year', 'desc')
            ->pluck('year');

        return view('peraturan.index', compact('peraturan', 'searchQuery', 'jenis_peraturan', 'available_years'));
    }

    /**
     * Tampilkan detail peraturan
     */
    public function show($slug)
    {
        $peraturan = Peraturan::with([
            'jenis', 'mencabut', 'diubah', 'mencabut_oleh', 'mengubah_oleh',
            'pasals' => function ($q) { $q->orderBy('id', 'asc'); }
        ])->where('slug', $slug)->firstOrFail();

        $peraturan->increment('view_count');

        // Related: Pastikan hanya merekomendasikan sesama Peraturan Perundang-undangan
        $relatedPeraturans = Peraturan::where('jenis_id', $peraturan->jenis_id)
            ->where('tipe_dokumen', 'Peraturan Perundang-undangan') 
            ->where('id', '!=', $peraturan->id)
            ->where('status', 'Berlaku')
            ->inRandomOrder()
            ->limit(5)
            ->get();

        $backUrl = session('last_search_url');
        if (!$backUrl || str_contains($backUrl, '/' . $slug) || str_contains($backUrl, 'peraturan/')) {
            $backUrl = route('peraturan');
        }

        return view('peraturan.show', compact('peraturan', 'relatedPeraturans', 'backUrl'));
    }

    /**
     * Download File
     */
    public function download($id)
    {
        $peraturan = Peraturan::findOrFail($id);
        $peraturan->increment('download_count');
        $path = $peraturan->lampiran_1;

        if (empty($path)) return back()->with('error', 'File lampiran tidak tersedia.');
        if (filter_var($path, FILTER_VALIDATE_URL)) return redirect()->away($path);
        if (Storage::disk('public')->exists($path)) return Storage::disk('public')->download($path);

        return back()->with('error', 'File tidak ditemukan di server.');
    }

    private function highlightWords($text, $query)
    {
        if (empty($query)) return $text;
        $words = explode(' ', $query);
        foreach ($words as $word) {
            if (strlen($word) > 2) {
                $quotedWord = preg_quote($word, '/');
                $text = preg_replace("/($quotedWord)/i", "<strong>$1</strong>", $text);
            }
        }
        return $text;
    }
}
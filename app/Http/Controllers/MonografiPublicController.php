<?php

namespace App\Http\Controllers;

use App\Models\Monografi; 
use App\Models\Jenis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MonografiPublicController extends Controller
{
    public function index(Request $request)
    {
        // Session untuk tombol kembali agar tidak nyasar ke halaman peraturan
        session()->put('peraturan_back_url', $request->fullUrl());

        // Query otomatis terfilter tipe 'monografi' karena Global Scope di Model
        $query = Monografi::query();

        // 1. Filter Dropdown Jenis
        if ($request->jenis) {
            $query->where('jenis_id', $request->jenis);
        }
        
        // 2. Filter Tahun
        if ($request->tahun) {
            $query->whereYear('tanggal_penetapan', $request->tahun);
        }
        
        // 3. Pencarian Kata Kunci
        if ($request->q) {
            $q = $request->q;
            $query->where(function($w) use ($q) {
                $w->where('judul', 'like', '%' . $q . '%')
                  ->orWhere('teu', 'like', '%' . $q . '%')
                  ->orWhere('isbn', 'like', '%' . $q . '%')
                  ->orWhere('nomor_panggil', 'like', '%' . $q . '%')
                  ->orWhere('subjek', 'like', '%' . $q . '%');
            });
            
            // Log pencarian
            DB::table('search_logs')->insertOrIgnore([
                'keyword' => $q, 
                'ip_address' => $request->ip(), 
                'created_at' => now()
            ]);
        }

        $peraturan = $query->with(['jenis'])
            ->orderBy('tanggal_penetapan', 'desc')
            ->paginate(9)
            ->withQueryString();
        
        $available_years = Monografi::selectRaw('YEAR(tanggal_penetapan) as year')
            ->whereNotNull('tanggal_penetapan')
            ->distinct()
            ->orderBy('year', 'desc')
            ->pluck('year');

        $usedJenisIds = Monografi::distinct()->pluck('jenis_id');
        $jenis_peraturan = Jenis::whereIn('id', $usedJenisIds)->get();

        // PERBAIKAN: Diarahkan ke view monografi.index, bukan peraturan.index
        return view('monografi.index', [
            'peraturan' => $peraturan, 
            'searchQuery' => $request->q, 
            'jenis_peraturan' => $jenis_peraturan, 
            'available_years' => $available_years, 
            'pageTitle' => 'Koleksi Monografi Hukum'
        ]);
    }

    public function show($slug)
    {
        $peraturan = Monografi::where('slug', $slug)->firstOrFail();
        $peraturan->increment('view_count');

        $relatedPeraturans = Monografi::where('id', '!=', $peraturan->id)
            ->where('subjek', 'like', '%' . $peraturan->subjek . '%')
            ->inRandomOrder()
            ->limit(5)
            ->get();

        if($relatedPeraturans->isEmpty()){
            $relatedPeraturans = Monografi::where('id', '!=', $peraturan->id)
                ->inRandomOrder()
                ->limit(5)
                ->get();
        }

        // PERBAIKAN: Diarahkan ke view monografi.show, bukan peraturan.show
        return view('monografi.show', compact('peraturan', 'relatedPeraturans'));
    }

    public function download($id)
    {
        $p = Monografi::findOrFail($id);
        
        if (!$p->lampiran_1) {
            return back()->with('error', 'Berkas digital belum tersedia.');
        }

        $p->increment('download_count');
        
        if (Storage::disk('public')->exists($p->lampiran_1)) {
            return Storage::disk('public')->download($p->lampiran_1);
        }
        
        return back()->with('error', 'File tidak ditemukan di server.');
    }
}
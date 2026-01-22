<?php

namespace App\Http\Controllers;

use App\Models\News;
use App\Models\Jenis;
use App\Models\Peraturan;
use Illuminate\Http\Request;

class BerandaPublicController extends Controller
{
    public function index()
    {
        // 1. Berita (Slider)
        $news = News::latest()->take(6)->get();

        // 2. Data untuk Filter: Jenis Peraturan
        $jenis_peraturan = Jenis::all();

        // 3. Data untuk Filter: Tahun (Unik dari database)
        $available_years = Peraturan::selectRaw('YEAR(tanggal_penetapan) as year')
            ->whereNotNull('tanggal_penetapan')
            ->distinct()
            ->orderBy('year', 'desc')
            ->pluck('year');

        // 4. [BARU] Data untuk Filter: Tipe Dokumen (Monografi, Peraturan, dll)
        $available_types = Peraturan::select('tipe_dokumen')
            ->whereNotNull('tipe_dokumen')
            ->distinct()
            ->orderBy('tipe_dokumen', 'asc')
            ->pluck('tipe_dokumen');

        return view('beranda', compact('news', 'jenis_peraturan', 'available_years', 'available_types'));
    }
}
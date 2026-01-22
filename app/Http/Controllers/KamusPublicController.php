<?php

namespace App\Http\Controllers;

use App\Models\Kamus; // Pastikan nama model sesuai Kamus
use Illuminate\Http\Request;

class KamusPublicController extends Controller
{
    /**
     * Menampilkan daftar istilah hukum untuk publik.
     */
    public function index(Request $request)
    {
        // 1. Ambil kata kunci pencarian dari input 'q'
        $search = $request->input('q');

        // 2. Query ke tabel kamus
        $query = Kamus::query();

        // 3. Logika Pencarian: Mencari di kolom 'istilah' atau 'definisi'
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('istilah', 'like', "%{$search}%")
                  ->orWhere('definisi', 'like', "%{$search}%")
                  ->orWhere('dasar_hukum', 'like', "%{$search}%");
            });
        }

        // 4. Urutkan berdasarkan Abjad A-Z dan gunakan Pagination
        // Variabel harus bernama $kamus agar sinkron dengan file Blade Anda
        $kamus = $query->orderBy('istilah', 'asc')->paginate(10)->withQueryString();

        // 5. Kirim data ke view 'kamus'
        return view('kamus', compact('kamus'));
    }

    /**
     * Menampilkan detail satu istilah (Opsional)
     */
    public function show($id)
    {
        $item = Kamus::findOrFail($id);
        return view('kamus_detail', compact('item'));
    }
}
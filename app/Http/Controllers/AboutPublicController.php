<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Settings; // Menggunakan model Settings (Jamak)
use Illuminate\View\View;

class AboutPublicController extends Controller
{
    /**
     * Menampilkan halaman Landasan Hukum
     */
    public function landasanHukum(): View 
    {
        // Mengambil string HTML dari database
        $content = Settings::getValue('about_landasan-hukum', '<p>Konten Landasan Hukum belum tersedia.</p>');
        return view('about.landasan', compact('content'));
    }

    /**
     * Menampilkan halaman Visi & Misi
     */
    public function visiMisi(): View 
    {
        // Mengambil string HTML dari database
        $content = Settings::getValue('about_visi-misi', '<p>Konten Visi & Misi belum tersedia.</p>');
        return view('about.visimisi', compact('content'));
    }

    /**
     * Menampilkan halaman Struktur Organisasi
     */
    public function struktur(): View 
    {
        // Mengambil string HTML (biasanya berisi gambar bagan)
        $content = Settings::getValue('about_struktur-organisasi', '<p>Konten Struktur Organisasi belum tersedia.</p>');
        return view('about.struktur', compact('content'));
    }

    /**
     * Menampilkan halaman SOP
     */
    public function sop(): View 
    {
        // Mengambil string HTML dari database
        $content = Settings::getValue('about_sop', '<p>Konten SOP belum tersedia.</p>');
        return view('about.sop', compact('content'));
    }

    /**
     * Menampilkan halaman Grafik Statistik
     */
    public function statistik(): View 
    {
        return view('about.statistik');
    }

    /**
     * Menampilkan halaman Hubungi Kami
     * Karena Model Settings sudah melakukan json_decode otomatis,
     * $content di sini akan menjadi Object (stdClass).
     */
    public function kontak(): View 
    {
        $content = Settings::getValue('about_hubungi-kami');
        
        // Jika data kosong atau bukan object, siapkan default agar blade tidak error
        if (!$content || !is_object($content)) {
            $content = (object) [
                'alamat' => 'Alamat belum diatur.',
                'email' => 'email@basarnas.go.id',
                'telepon' => '-',
                'whatsapp' => '-',
                'map_url' => ''
            ];
        }

        return view('about.kontak', compact('content'));
    }

    /**
     * Menampilkan halaman Laporan Tahunan
     */
    public function laporan(): View 
    {
        return view('about.laporan');
    }
}
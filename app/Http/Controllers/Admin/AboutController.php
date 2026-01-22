<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\About; // Menggunakan model About
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AboutController extends Controller
{
    /**
     * Menampilkan halaman index About dengan sistem Tab
     */
    public function index(Request $request)
    {
        $activeTab = $request->get('tab', 'landasan-hukum');

        $tabs = [
            'landasan-hukum'      => ['label' => 'Landasan Hukum', 'icon' => 'bi-gavel'],
            'visi-misi'           => ['label' => 'Visi Misi', 'icon' => 'bi-eye'],
            'struktur-organisasi' => ['label' => 'Struktur Organisasi', 'icon' => 'bi-diagram-3'],
            'sop'                 => ['label' => 'SOP', 'icon' => 'bi-file-earmark-text'],
            'grafik-statistik'    => ['label' => 'Grafik Statistik', 'icon' => 'bi-graph-up'],
            'hubungi-kami'        => ['label' => 'Hubungi Kami', 'icon' => 'bi-telephone'],
            'laporan-tahunan'     => ['label' => 'Laporan Tahunan', 'icon' => 'bi-journal-check'],
        ];

        // Mengambil data menggunakan Model About (Otomatis handle JSON jika ada)
        $key = 'about_' . $activeTab;
        $content = About::getValue($key);

        // Ambil data mentah untuk statistik update terakhir
        $rawData = About::where('key', $key)->first();
        
        $totalSections = count($tabs);
        $lastUpdate = $rawData ? Carbon::parse($rawData->updated_at)->format('d M Y H:i') : 'Belum ada update';

        return view('admin.about.index', compact(
            'tabs', 
            'activeTab', 
            'content', 
            'totalSections', 
            'lastUpdate'
        ));
    }

    /**
     * Menyimpan atau memperbarui konten
     */
    public function update(Request $request)
    {
        $tab = $request->tab;
        $key = 'about_' . $tab;

        // Jika Tab adalah Hubungi Kami, simpan sebagai Array (akan jadi JSON di Model)
        if ($tab == 'hubungi-kami') {
            $request->validate([
                'alamat'   => 'required',
                'email'    => 'required|email',
                'telepon'  => 'required',
                'whatsapp' => 'required',
                'map_url'  => 'required',
            ]);

            $value = $request->only(['alamat', 'email', 'telepon', 'whatsapp', 'map_url']);
            About::setValue($key, $value);

        } else {
            // Jika Tab adalah Konten Biasa (Summernote)
            $request->validate([
                'content' => 'required',
            ]);

            About::setValue($key, $request->content);
        }

        // Log Aktivitas sederhana
        DB::table('activity_logs')->insert([
            'user_name'  => auth()->user()->name ?? 'Admin',
            'activity'   => "Memperbarui bagian About: " . ucwords(str_replace('-', ' ', $tab)),
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.about.index', ['tab' => $tab])
            ->with('success', 'Konten berhasil diperbarui.');
    }
}
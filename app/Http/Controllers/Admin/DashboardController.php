<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Tampilan Utama Dashboard Admin JDIH/Prosun
     */
    public function index()
    {
        // 1. Ambil Log Aktivitas Terbaru
        $activityLogs = [];
        try {
            $activityLogs = DB::table('activity_logs')
                ->orderBy('id', 'desc')
                ->take(10)
                ->get();
        } catch (\Exception $e) { 
            $activityLogs = []; 
        }

        // 2. Ambil Statistik Utama (Hitungan Real)
        $totalDokumen = 0;
        $totalProsun = 0;
        $totalKerjasama = 0;
        $totalAdvokasi = 0;

        try { $totalDokumen = DB::table('dokumen_hukum')->count(); } catch (\Exception $e) {}
        try { $totalProsun = DB::table('prosuns')->count(); } catch (\Exception $e) {}
        try { $totalKerjasama = DB::table('kerjasama')->count(); } catch (\Exception $e) {}
        try { $totalAdvokasi = DB::table('advokasi')->count(); } catch (\Exception $e) {}

        // 3. Ambil Kata Kunci Terbanyak
        $topSearches = [];
        try {
            $topSearches = DB::table('search_logs')
                ->select('keyword', DB::raw('count(*) as count'))
                ->groupBy('keyword')
                ->orderBy('count', 'desc')
                ->take(5)
                ->get();
        } catch (\Exception $e) {
            $topSearches = [];
        }

        // 4. Ambil Peraturan Terbaru untuk Tabel
        $peraturanTerbaru = [];
        try {
            $peraturanTerbaru = DB::table('dokumen_hukum')
                ->select('judul', 'status', 'id')
                ->orderBy('id', 'desc')
                ->take(5)
                ->get();
        } catch (\Exception $e) { 
            $peraturanTerbaru = []; 
        }

        /**
         * 5. DATA PENGUNJUNG (GRAFIK & PERSENTASE)
         */
        $visitorLabels = [];
        $visitorValues = [];
        $totalVisitorCount = 0;
        $visitorDiff = 0;
        $visitorDirection = 'up';

        try {
            $totalVisitorCount = DB::table('visitor_logs')->count();
            
            $daftarHari = [
                'Sunday'    => 'Min', 'Monday'    => 'Sen', 'Tuesday'   => 'Sel',
                'Wednesday' => 'Rab', 'Thursday'  => 'Kam', 'Friday'    => 'Jum',
                'Saturday'  => 'Sab'
            ];

            for ($i = 6; $i >= 0; $i--) {
                $tanggal = Carbon::now()->subDays($i);
                $formatTanggal = $tanggal->format('Y-m-d');
                $namaHariInggris = $tanggal->format('l');
                $visitorLabels[] = $daftarHari[$namaHariInggris] ?? substr($namaHariInggris, 0, 3);
                
                $count = DB::table('visitor_logs')->where('visit_date', $formatTanggal)->count();
                $visitorValues[] = $count;
            }

            $todayCount = DB::table('visitor_logs')->where('visit_date', Carbon::today()->format('Y-m-d'))->count();
            $yesterdayCount = DB::table('visitor_logs')->where('visit_date', Carbon::yesterday()->format('Y-m-d'))->count();

            if ($yesterdayCount > 0) {
                $selisih = (($todayCount - $yesterdayCount) / $yesterdayCount) * 100;
                $visitorDirection = ($selisih >= 0) ? 'up' : 'down';
                $visitorDiff = abs($selisih);
            } else {
                $visitorDiff = ($todayCount > 0) ? 100 : 0;
                $visitorDirection = 'up';
            }
        } catch (\Exception $e) {
            $visitorLabels = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
            $visitorValues = [0,0,0,0,0,0,0];
        }

        /**
         * 6. DATA PETA (VERSI OPTIMAL)
         * Mengambil data murni dari database tanpa mapping berat di sisi server.
         * Filter data sampah agar tidak dikirim ke view.
         */
        $provinceStats = [];
        try {
            $provinceStats = DB::table('visitor_logs')
                ->select('province', DB::raw('count(*) as total'))
                ->whereNotNull('province')
                ->whereNotIn('province', ['Unknown', 'Lokal', 'Connection Error', 'Tidak Diketahui', 'Luar Negeri'])
                ->groupBy('province')
                ->get()
                ->pluck('total', 'province'); // Menghasilkan array: ["Jawa Tengah" => 5, "DKI Jakarta" => 10]
        } catch (\Exception $e) {
            $provinceStats = [];
        }

        // 7. Render View dengan data lengkap
        return view('admin.dashboard', compact(
            'activityLogs', 
            'totalDokumen', 
            'totalProsun', 
            'totalKerjasama',
            'totalAdvokasi', 
            'topSearches', 
            'peraturanTerbaru',
            'visitorLabels', 
            'visitorValues', 
            'totalVisitorCount', 
            'provinceStats',
            'visitorDiff', 
            'visitorDirection'
        ));
    }
}
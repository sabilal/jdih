<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Settings; 
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SettingsController extends Controller
{
    /**
     * Menampilkan halaman Pengaturan dengan sistem Tab
     */
    public function index(Request $request)
    {
        // 1. Ambil tab aktif dari URL, default ke 'system'
        $activeTab = $request->get('tab', 'system');

        // 2. Ambil semua data settings (untuk tab 'content' dan 'theme')
        $settings = Settings::pluck('value', 'key');

        // 3. Ambil data Log Aktivitas (untuk tab 'log')
        $activityLogs = DB::table('activity_logs')
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        // 4. Ambil data Log Pengunjung dengan Pagination (untuk tab 'visitor')
        $visitorLogs = DB::table('visitor_logs')
            ->orderBy('visit_date', 'desc')
            ->paginate(10)
            ->withQueryString();

        // 5. Data tambahan untuk statistik (opsional jika card atas diaktifkan kembali)
        $lastSync = cache()->get('last_csv_sync') ?? 'Never';

        return view('admin.settings.index', compact(
            'settings', 
            'activeTab', 
            'activityLogs', 
            'visitorLogs',
            'lastSync'
        ));
    }

    /**
     * Menyimpan pengaturan (untuk tab Content dan Theme)
     */
    public function store(Request $request)
    {
        // Kita ambil semua input kecuali token dan current_tab
        $inputs = $request->except(['_token', 'current_tab']);

        foreach ($inputs as $key => $value) {
            Settings::setValue($key, $value);
        }

        // Log Aktivitas
        $this->logActivity("Memperbarui Pengaturan pada Tab: " . ucfirst($request->current_tab), $request);

        return redirect()->route('admin.settings.index', ['tab' => $request->current_tab])
            ->with('success', 'Pengaturan berhasil diperbarui.');
    }

    /**
     * Reset Cache CSV (Tab System)
     */
    public function resetCache(Request $request)
    {
        // Logika reset cache sesuai sistem Anda
        cache()->forget('produk_hukum_data');
        cache()->forget('last_csv_sync');

        $this->logActivity("Melakukan Reset Cache CSV / Sinkronisasi Ulang", $request);

        return back()->with('success', 'Cache CSV telah dibersihkan. Sistem akan menyinkronkan ulang pada akses berikutnya.');
    }

    /**
     * Bersihkan Log Pengunjung (Tab System)
     */
    public function clearVisitorLogs(Request $request)
    {
        DB::table('visitor_logs')->truncate();

        $this->logActivity("Membersihkan seluruh Log Pengunjung", $request);

        return back()->with('success', 'Log pengunjung telah dibersihkan.');
    }

    /**
     * Helper Log Aktivitas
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
}
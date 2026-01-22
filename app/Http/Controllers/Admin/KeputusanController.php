<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Pagination\LengthAwarePaginator;
use Carbon\Carbon;

class KeputusanController extends Controller
{
    /**
     * Helper untuk mencatat log aktivitas ke database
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

    public function index(Request $request)
    {
        // 1. Ambil Data dari CSV Google Sheets
        $url = "https://docs.google.com/spreadsheets/d/e/2PACX-1vTdfSBHBuloEL2ucbmuWmW3AmgIABF0097PAre65Xw-Y9l30pZklXCkDw9AEjTjqL1AoEoSHONJc_42/pub?gid=1685891121&single=true&output=csv";
        
        $csvData = [];
        try {
            if (($handle = fopen($url, "r")) !== FALSE) {
                fgetcsv($handle); // Skip header CSV
                while (($row = fgetcsv($handle)) !== FALSE) {
                    if (isset($row[1])) {
                        $csvData[] = [
                            'id_urut'    => $row[0],
                            'nomor'      => trim($row[1]),
                            'tanggal'    => $row[2],
                            'tentang'    => $row[4],
                            'pemrakarsa' => $row[8],
                            'link'       => $row[10],
                        ];
                    }
                }
                fclose($handle);
            }
        } catch (\Exception $e) {
            return "Gagal membaca data CSV. Periksa koneksi internet.";
        }

        // 2. Ambil Status Moderasi dari Database
        $dbSettings = DB::table('keputusan')->pluck('is_published', 'nomor_sk')->toArray();

        // 3. Mapping Data Awal & Ekstrak Tahun (4 Digit Terakhir)
        $allData = collect($csvData)->map(function($item) use ($dbSettings) {
            $item['is_published'] = isset($dbSettings[$item['nomor']]) 
                                    ? (bool)$dbSettings[$item['nomor']] 
                                    : true;
            
            $tglRaw = trim($item['tanggal']);
            $item['tahun_ekstrak'] = (strlen($tglRaw) >= 4) ? substr($tglRaw, -4) : null;
            
            return (object) $item;
        });

        // 4. Terapkan Filter pada Data
        $filtered = $allData;

        if ($request->filled('search')) {
            $search = strtolower($request->search);
            $filtered = $filtered->filter(fn($item) => 
                str_contains(strtolower($item->tentang), $search) || 
                str_contains(strtolower($item->nomor), $search)
            );
        }

        if ($request->filled('tahun') && $request->tahun !== 'all') {
            $filtered = $filtered->filter(fn($item) => $item->tahun_ekstrak == $request->tahun);
        }

        if ($request->filled('pemrakarsa') && $request->pemrakarsa !== 'all') {
            $filtered = $filtered->filter(fn($item) => $item->pemrakarsa === $request->pemrakarsa);
        }

        // 5. Hitung Statistik Card (Dinamis sesuai Filter)
        $total = $filtered->count();
        $berlaku = $filtered->where('is_published', true)->count();
        $sembunyi = $filtered->where('is_published', false)->count();
        
        // Data Terbaru dalam 7 hari terakhir (Pakai Timezone Jakarta)
        $terbaru = $filtered->filter(function($item) {
            try {
                $dateStr = str_replace('-', '/', $item->tanggal);
                return Carbon::createFromFormat('d/m/Y', $dateStr, 'Asia/Jakarta')
                             ->greaterThanOrEqualTo(now('Asia/Jakarta')->subDays(7));
            } catch (\Exception $e) { return false; }
        })->count();

        // 6. Logika Status Sync (Timezone Jakarta)
        $lastSync = Cache::get('last_keputusan_sync', 'Belum Pernah');
        $isStale = false;
        
        if ($lastSync !== 'Belum Pernah') {
            $nowJakarta = Carbon::now('Asia/Jakarta');
            $lastSyncTime = Carbon::createFromFormat('d/m/Y H:i', $lastSync, 'Asia/Jakarta');
            
            // Set merah jika sudah lebih dari 60 menit
            $isStale = $lastSyncTime->diffInMinutes($nowJakarta) >= 60;
        } else {
            $isStale = true;
        }

        // 7. Pagination Manual
        $perPage = 10;
        $page = $request->get('page', 1);
        $keputusans = new LengthAwarePaginator(
            $filtered->sortByDesc('id_urut')->forPage($page, $perPage),
            $filtered->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // 8. Data Dropdown
        $tahunTersedia = $allData->pluck('tahun_ekstrak')->filter(fn($t) => is_numeric($t))->unique()->sortDesc();
        $pemrakarsaTersedia = $allData->pluck('pemrakarsa')->filter()->unique()->sort();

        return view('admin.keputusan.index', compact(
            'keputusans', 'total', 'berlaku', 'sembunyi', 'terbaru', 
            'tahunTersedia', 'pemrakarsaTersedia', 'lastSync', 'isStale'
        ));
    }

    public function togglePublish(Request $request, $nomor_sk)
    {
        $nomor_sk = urldecode($nomor_sk);
        $setting = DB::table('keputusan')->where('nomor_sk', $nomor_sk)->first();

        if ($setting) {
            // Jika data ada di DB (saat ini sedang disembunyikan),
            // maka HAPUS record-nya agar statusnya kembali ke default (TAMPIL)
            DB::table('keputusan')->where('nomor_sk', $nomor_sk)->delete();
            $msg = 'Data sekarang ditampilkan kembali (Record dihapus dari DB)';
            
            // CATAT LOG
            $this->logActivity("Menampilkan kembali Salinan Keputusan Nomor: " . $nomor_sk, $request);
        } else {
            // Jika data TIDAK ADA di DB (saat ini sedang tampil),
            // maka MASUKKAN ke DB dengan is_published = 0 agar SEMBUNYI
            DB::table('keputusan')->insert([
                'nomor_sk'     => $nomor_sk,
                'is_published' => 0, 
                'created_at'   => Carbon::now('Asia/Jakarta'),
                'updated_at'   => Carbon::now('Asia/Jakarta')
            ]);
            $msg = 'Data berhasil disembunyikan (Record ditambahkan ke DB)';
            
            // CATAT LOG
            $this->logActivity("Menyembunyikan Salinan Keputusan Nomor: " . $nomor_sk, $request);
        }

        return back()->with('success', $msg);
    }

    public function sync(Request $request)
    {
        // Paksa simpan waktu Jakarta ke Cache
        $waktuJakarta = Carbon::now('Asia/Jakarta')->format('d/m/Y H:i');
        Cache::put('last_keputusan_sync', $waktuJakarta);

        // CATAT LOG
        $this->logActivity("Melakukan Sinkronisasi Data Salinan Keputusan dari Google Sheets", $request);

        return redirect()->route('admin.keputusan.index')->with('success', 'Data Sync Berhasil!');
    }
}
<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Pagination\LengthAwarePaginator;

class KeputusanPublicController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->input('q');
        $tahunFilter = $request->input('tahun');
        
        // 1. Ambil Data CSV dengan Cache
        $allKeputusanCsv = Cache::remember('keputusan_public_data_v1', 600, function () {
            $url = "https://docs.google.com/spreadsheets/d/e/2PACX-1vTdfSBHBuloEL2ucbmuWmW3AmgIABF0097PAre65Xw-Y9l30pZklXCkDw9AEjTjqL1AoEoSHONJc_42/pub?gid=1685891121&single=true&output=csv";
            $data = [];
            
            try {
                if (($handle = fopen($url, "r")) !== FALSE) {
                    fgetcsv($handle); // Skip header
                    while (($row = fgetcsv($handle)) !== FALSE) {
                        if (isset($row[2]) && trim($row[2]) !== '') {
                            $data[] = [
                                'id_urut'    => (int) ($row[0] ?? 0),
                                'nomor'      => trim($row[1] ?? '—'),
                                'tanggal'    => $row[2] ?? '—',
                                'tentang'    => $row[4] ?? '—',
                                'pemrakarsa' => $row[8] ?? '—',
                                'link'       => $row[10] ?? '',
                            ];
                        }
                    }
                    fclose($handle);
                }
            } catch (\Exception $e) { $data = []; }
            return $data;
        });

        // 2. AMBIL STATUS MODERASI DARI DATABASE (Sinkron dengan Admin)
        $dbSettings = DB::table('keputusan')->pluck('is_published', 'nomor_sk')->toArray();

        // 3. FILTER HANYA YANG DIIZINKAN TAMPIL (Logika Opt-out)
        $filtered = collect($allKeputusanCsv)->map(function($item) use ($dbSettings) {
            // Cek status di database. Jika tidak ada, default TRUE (tampil)
            $item['is_published'] = isset($dbSettings[$item['nomor']]) 
                                    ? (bool)$dbSettings[$item['nomor']] 
                                    : true;
            
            // Ekstrak tahun untuk filter publik
            $tglRaw = trim($item['tanggal']);
            $item['tahun'] = (strlen($tglRaw) >= 4) ? substr($tglRaw, -4) : null;
            
            return (object) $item;
        })->where('is_published', true); // <--- INI KUNCINYA: Hanya ambil yang di-publish

        // 4. Logika Pencarian Publik
        if ($search) {
            $query = strtolower($search);
            $filtered = $filtered->filter(function ($item) use ($query) {
                return Str::contains(strtolower($item->tentang), $query) || 
                       Str::contains(strtolower($item->nomor), $query);
            });
        }

        // 5. Filter Tahun (Jika ingin ada filter tahun di publik juga)
        if ($tahunFilter && $tahunFilter !== 'all') {
            $filtered = $filtered->where('tahun', $tahunFilter);
        }

        // 6. Sorting: ID Terbesar ke Terkecil
        $sorted = $filtered->sortByDesc('id_urut');

        // 7. Pagination Manual
        $perPage = 10;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();
        $currentItems = $sorted->slice(($currentPage - 1) * $perPage, $perPage)->all();
        
        $keputusan = new LengthAwarePaginator(
            $currentItems, 
            $sorted->count(), 
            $perPage, 
            $currentPage, 
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // Ambil daftar tahun untuk filter di view publik
        $tahunTersedia = collect($allKeputusanCsv)->map(function($item) {
            return substr(trim($item['tanggal']), -4);
        })->filter(fn($t) => is_numeric($t))->unique()->sortDesc();

        return view('keputusan', compact('keputusan', 'tahunTersedia'));
    }
}
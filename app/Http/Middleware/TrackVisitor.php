<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;

class TrackVisitor
{
    public function handle(Request $request, Closure $next)
    {
        $ip = $request->ip();
        if ($request->header('cf-connecting-ip')) {
            $ip = $request->header('cf-connecting-ip');
        }
        
        $today = Carbon::today()->toDateString();
        $userAgent = $request->header('User-Agent');

        $log = DB::table('visitor_logs')
            ->where('ip_address', $ip)
            ->where('visit_date', $today)
            ->first();

        if ($log) {
            DB::table('visitor_logs')
                ->where('id', $log->id)
                ->update([
                    'hits' => $log->hits + 1,
                    'last_seen' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ]);
        } else {
            $city = 'Tidak Diketahui';
            $province = 'Tidak Diketahui';
            $location = 'Tidak Diketahui';
            
            try {
                if ($ip !== '127.0.0.1' && $ip !== '::1' && !str_starts_with($ip, '172.')) {
                    $response = Http::timeout(3)->get("http://ip-api.com/json/{$ip}?lang=id");
                    
                    if ($response->successful()) {
                        $data = $response->json();
                        if ($data['status'] === 'success') {
                            $rawProvince = $data['regionName'] ?? 'Tidak Diketahui';
                            $city = $data['city'] ?? 'Tidak Diketahui';

                            // --- MAPPING OTOMATIS SEBELUM SIMPAN KE DATABASE ---
                            $mappingIndo = [
                                'Central Java'      => 'Jawa Tengah',
                                'West Java'         => 'Jawa Barat',
                                'East Java'         => 'Jawa Timur',
                                'Jakarta'           => 'DKI Jakarta',
                                'Jakarta Raya'      => 'DKI Jakarta',
                                'Special Region of Yogyakarta' => 'Yogyakarta',
                                'Banten'            => 'Banten',
                                'Riau Islands'      => 'Kepulauan Riau',
                                'East Kalimantan'   => 'Kalimantan Timur',
                                'West Kalimantan'   => 'Kalimantan Barat',
                                'South Sulawesi'    => 'Sulawesi Selatan',
                                'North Sumatra'     => 'Sumatera Utara',
                                'South Sumatra'     => 'Sumatera Selatan',
                                'Bali'              => 'Bali',
                            ];

                            // Gunakan hasil mapping jika ada, jika tidak gunakan nama asli dari API
                            $province = $mappingIndo[$rawProvince] ?? $rawProvince;

                            // Jika Luar Negeri, tandai agar tidak merusak Peta Indonesia
                            if (($data['countryCode'] ?? 'ID') !== 'ID') {
                                $province = 'Luar Negeri';
                            }

                            $location = $city . ', ' . ($data['country'] ?? 'Indonesia');
                        }
                    }
                }
            } catch (\Exception $e) {
                \Log::warning("Visitor Tracking Error: " . $e->getMessage());
            }

            DB::table('visitor_logs')->insert([
                'ip_address' => $ip,
                'location'   => $location,
                'city'       => $city,
                'province'   => $province, // Data tersimpan sudah rapi (Jawa Tengah, DKI Jakarta, dll)
                'browser'    => $userAgent,
                'visit_date' => $today,
                'hits'       => 1,
                'last_seen'  => Carbon::now(),
                'created_at' => Carbon::now(),
                'updated_at' => Carbon::now(),
            ]);
        }

        return $next($request);
    }
}
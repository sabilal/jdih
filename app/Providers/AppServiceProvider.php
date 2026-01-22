<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\URL; // Untuk HTTPS
use Illuminate\Support\Facades\RateLimiter; // Untuk Rate Limiting
use Illuminate\Cache\RateLimiting\Limit; // Untuk Batasan Limit
use Illuminate\Http\Request; // Untuk menangkap data request/IP
use App\Models\News;
use App\Models\Articles;
use App\Models\Peraturan;
use Carbon\Carbon;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot()
    {
        // 1. PAKSA HTTPS
        // Memastikan semua link asset, route, dan file di tab baru selalu aman dan preview WA muncul
        if (config('app.env') === 'production' || env('FORCE_HTTPS', false)) {
            URL::forceScheme('https');
        }

        // 2. KONFIGURASI RATE LIMITER (Pertahanan Serangan Cyber)
        
        // Proteksi Login Admin: Maksimal 5 percobaan per menit per alamat IP
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->ip())->response(function () {
                return back()->with('error', 'Terlalu banyak percobaan login. Silakan coba lagi dalam 1 menit.');
            });
        });

        // Proteksi Webhook Telegram: Maksimal 30 pesan per menit per alamat IP (Mencegah Spam)
        RateLimiter::for('webhook', function (Request $request) {
            return Limit::perMinute(30)->by($request->ip());
        });

        // 3. VIEW COMPOSER (Data Sidebar Admin)
        // Bagikan data jumlah approval ke sidebar admin secara otomatis
        View::composer('admin.layouts.sidebar', function ($view) {
            // Jumlah berita belum diapprove
            $unapprovedNewsCount = News::where('is_approved', false)->count();

            // Jumlah artikel belum diapprove
            $unapprovedArticlesCount = Articles::where('is_approved', false)->count();

            // Jumlah peraturan evaluasi: status = 'berlaku' & tanggal_penetapan > 5 tahun
            $evaluasiCount = Peraturan::peraturanOnly()
                ->where('status', 'berlaku')
                ->where('tanggal_penetapan', '<=', Carbon::now()->subYears(5)->toDateString())
                ->count();

            $view->with([
                'unapprovedNewsCount' => $unapprovedNewsCount,
                'unapprovedArticlesCount' => $unapprovedArticlesCount,
                'evaluasiCount' => $evaluasiCount,
            ]);
        });
    }
}
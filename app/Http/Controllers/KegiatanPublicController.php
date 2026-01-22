<?php

namespace App\Http\Controllers;

use App\Models\Kegiatan;
use Illuminate\Http\Request;
use Carbon\Carbon;

class KegiatanPublicController extends Controller
{
    public function index(Request $request)
    {
        // Set Lokal Indonesia
        Carbon::setLocale('id');

        $view = $request->input('view', 'month'); 
        $dateParam = $request->input('date', now()->format('Y-m-d'));
        
        try {
            $currentDate = Carbon::parse($dateParam);
        } catch (\Exception $e) {
            $currentDate = now();
        }

        $startDate = $currentDate->copy();
        $endDate = $currentDate->copy();
        $label = '';

        // Tentukan Rentang View
        switch ($view) {
            case 'day':
                $startDate->startOfDay();
                $endDate->endOfDay();
                // Format: Senin, 1 Januari 2026 (Tanpa 0 di depan tanggal)
                $label = $currentDate->translatedFormat('l, j F Y');
                break;
            case 'week':
                $startDate->startOfWeek(Carbon::MONDAY);
                $endDate->endOfWeek(Carbon::SUNDAY);
                // Format: 1 - 7 Januari 2026
                $label = $startDate->translatedFormat('j') . ' - ' . $endDate->translatedFormat('j F Y');
                break;
            case 'year':
                $startDate->startOfYear();
                $endDate->endOfYear();
                $label = "Tahun " . $currentDate->format('Y');
                break;
            default: // month
                $view = 'month';
                $startDate->startOfMonth();
                $endDate->endOfMonth();
                $label = $currentDate->translatedFormat('F Y');
                break;
        }

        // Navigasi
        $prevDate = $currentDate->copy();
        $nextDate = $currentDate->copy();

        if ($view === 'day') { $prevDate->subDay(); $nextDate->addDay(); }
        elseif ($view === 'week') { $prevDate->subWeek(); $nextDate->addWeek(); }
        elseif ($view === 'month') { $prevDate->subMonth(); $nextDate->addMonth(); }
        elseif ($view === 'year') { $prevDate->subYear(); $nextDate->addYear(); }

        // Query: Ambil SEMUA kegiatan yang menyentuh rentang waktu ini
        // Logika: (StartA <= EndB) and (EndA >= StartB)
        $kegiatans = Kegiatan::where(function($query) use ($startDate, $endDate) {
            $query->whereDate('tanggal_mulai', '<=', $endDate)
                  ->whereDate('tanggal_selesai', '>=', $startDate);
        })
        ->orderBy('tanggal_mulai', 'asc')
        ->get();

        return view('kegiatan.index', compact(
            'kegiatans', 'view', 'currentDate', 'label', 
            'prevDate', 'nextDate', 'startDate', 'endDate'
        ));
    }
}
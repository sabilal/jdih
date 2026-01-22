<?php

namespace App\Http\Controllers;

use App\Models\Event; // Pastikan Model di-import
use Illuminate\Http\Request;

class EventPublicController extends Controller
{
    /**
     * Menampilkan daftar event/kegiatan.
     */
    public function index()
    {
        // Mengambil data yang hanya sudah dipublikasikan (is_published = 1)
        // Diurutkan dari yang terbaru berdasarkan tanggal kegiatan
        $events = Event::published()
                        ->orderBy('tanggal_ditetapkan', 'desc')
                        ->paginate(9); // Menggunakan pagination agar tidak berat

        return view('events.index', compact('events'));
    }

    /**
     * Menampilkan detail satu event secara spesifik.
     */
    public function show($slug)
    {
        // Mencari event berdasarkan slug unik
        $event = Event::where('slug', $slug)->firstOrFail();

        return view('events.show', compact('event'));
    }
}
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class EventController extends Controller
{
    /**
     * Helper untuk mencatat log aktivitas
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

    public function index()
    {
        $events = Event::latest()->paginate(10);
        return view('admin.events.index', compact('events'));
    }

    public function create()
    {
        return view('admin.events.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            'tentang' => 'required',
            'jenis' => 'required',
            'tahun' => 'required|numeric',
            'tanggal_ditetapkan' => 'required|date',
        ]);

        // --- PROTEKSI XSS (Input Sanitization) ---
        $allowed_tags = '<p><a><b><i><u><ul><li><ol><table><tr><td><th><thead><tbody><br><strong><em><h1><h2><h3><h4><h5><h6>';
        $clean_abstrak = strip_tags($request->abstrak, $allowed_tags);

        // Menggabungkan array label dan url menjadi satu array JSON
        $links = [];
        if ($request->link_labels) {
            foreach ($request->link_labels as $index => $label) {
                if ($label && $request->link_urls[$index]) {
                    $links[$label] = $request->link_urls[$index];
                }
            }
        }

        Event::create([
            'nomor' => $request->nomor,
            'jenis' => $request->jenis,
            'tahun' => $request->tahun,
            'tentang' => $request->tentang,
            'tanggal_ditetapkan' => $request->tanggal_ditetapkan,
            'lokasi' => $request->lokasi,
            'abstrak' => $clean_abstrak, // Menggunakan data yang sudah bersih
            'image' => $request->image,
            'links' => $links, // Disimpan sebagai JSON
            'is_published' => $request->has('is_published')
        ]);

        // CATAT LOG
        $this->logActivity("Membuat Event Baru: " . Str::limit($request->tentang, 50), $request);

        return redirect()->route('admin.events.index')->with('success', 'Event berhasil ditambahkan');
    }

    public function edit(Event $event)
    {
        return view('admin.events.edit', compact('event'));
    }

    public function update(Request $request, Event $event)
    {
        $request->validate([
            'tentang' => 'required',
            'jenis' => 'required',
            'tahun' => 'required|numeric',
            'tanggal_ditetapkan' => 'required|date',
        ]);

        // --- PROTEKSI XSS (Input Sanitization) ---
        $allowed_tags = '<p><a><b><i><u><ul><li><ol><table><tr><td><th><thead><tbody><br><strong><em><h1><h2><h3><h4><h5><h6>';
        $clean_abstrak = strip_tags($request->abstrak, $allowed_tags);

        // Logika update sama dengan store...
        $links = [];
        if ($request->link_labels) {
            foreach ($request->link_labels as $index => $label) {
                if ($label && $request->link_urls[$index]) {
                    $links[$label] = $request->link_urls[$index];
                }
            }
        }

        $event->update([
            'nomor' => $request->nomor,
            'jenis' => $request->jenis,
            'tahun' => $request->tahun,
            'tentang' => $request->tentang,
            'tanggal_ditetapkan' => $request->tanggal_ditetapkan,
            'lokasi' => $request->lokasi,
            'abstrak' => $clean_abstrak, // Menggunakan data yang sudah bersih
            'image' => $request->image,
            'links' => $links,
            'is_published' => $request->has('is_published')
        ]);

        // CATAT LOG
        $this->logActivity("Memperbarui Event: " . Str::limit($request->tentang, 50), $request);

        return redirect()->route('admin.events.index')->with('success', 'Event berhasil diperbarui');
    }

    public function destroy(Request $request, Event $event)
    {
        $tentang = $event->tentang;
        $event->delete();

        // CATAT LOG
        $this->logActivity("Menghapus Event: " . Str::limit($tentang, 50), $request);

        return back()->with('success', 'Event berhasil dihapus');
    }
}
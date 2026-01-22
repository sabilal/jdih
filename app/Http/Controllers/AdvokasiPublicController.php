<?php

namespace App\Http\Controllers;

use App\Models\Advokasi;
use App\Models\SubAdvokasi;
use App\Models\UnitKerja;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http; // Untuk API Fonnte
use Illuminate\Support\Facades\Log;
use Illuminate\Http\RedirectResponse;

class AdvokasiPublicController extends Controller
{
    /**
     * Menampilkan daftar layanan advokasi (Halaman Utama)
     */
    public function index(Request $request): View
    {
        $search = $request->input('q');
        $unitKerjaFilter = $request->input('unit_kerja');
        $year = $request->input('tahun');

        if (!$request->has('tahun') && !$request->has('q') && !$request->has('unit_kerja')) {
            $year = (string) Carbon::now()->year;
        }

        $advokasiQuery = Advokasi::with(['subAdvokasi' => function($query) {
            $query->orderBy('id', 'asc'); 
        }, 'unitKerja']);

        if ($year !== null && $year !== '' && $year !== 'all') {
            $advokasiQuery->whereYear('target', $year);
        }

        if ($unitKerjaFilter && $unitKerjaFilter !== 'all') {
            $advokasiQuery->whereHas('unitKerja', function($q) use ($unitKerjaFilter) {
                $q->where('nama', $unitKerjaFilter);
            });
        }

        if ($search) {
            $advokasiQuery->where('judul', 'like', "%{$search}%");
        }

        $advokasis = $advokasiQuery->orderBy('target', 'asc')->get();

        $dataAdvokasi = $advokasis->map(function($a) {
            $totalSub = $a->subAdvokasi->count();
            $selesaiSub = $a->subAdvokasi->where('status', 'Selesai')->count();
            
            $advokasiData = $a->toArray();
            $advokasiData['pemohon'] = $a->unitKerja->nama ?? 'Unit Tidak Diketahui';
            $advokasiData['progress_count'] = $selesaiSub;
            $advokasiData['total_count'] = $totalSub;
            
            $advokasiData['steps'] = $a->subAdvokasi->map(function($s) {
                return [
                    'id'            => $s->id,
                    'label'         => $s->judul,
                    'date'          => $s->tanggal ? Carbon::parse($s->tanggal)->translatedFormat('d M Y') : null,
                    'desc'          => $s->keterangan ?? '-',
                    'detail'        => $s->keterangan ?? '-',
                    'status'        => $s->status ?? 'Proses',
                    'document_path' => $s->document_path,
                    'is_public'     => (bool)$s->is_public,
                    'doc_link'      => $s->document_path ? route('subadvokasi.document.view', $s->id) : null,
                ];
            })->toArray();
            
            return $advokasiData;
        });

        $tahunTersedia = Advokasi::selectRaw('YEAR(target) as tahun')
            ->whereNotNull('target')
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->toArray();

        $currentYear = Carbon::now()->year;
        $availableUnits = UnitKerja::orderBy('nama', 'asc')->get();

        return view('advokasi', [
            'advokasis'      => $dataAdvokasi,
            'tahunTersedia'  => $tahunTersedia,
            'availableUnits' => $availableUnits,
            'year'           => $year, 
            'currentYear'    => $currentYear
        ]);
    }

    /**
     * Tampilan Halaman Form Permohonan Baru
     */
    public function create(): View
    {
        $availableUnits = UnitKerja::orderBy('nama', 'asc')->get();
        return view('advokasicreate', compact('availableUnits'));
    }

    /**
     * Proses Simpan Data & Notifikasi WA
     */
    public function store(Request $request): RedirectResponse
    {
        // Validasi data input
        $validated = $request->validate([
            'nama_pemohon'  => 'required|string|max:255',
            'jabatan'       => 'required|string|max:255',
            'unit_kerja_id' => 'required|exists:unit_kerja,id',
            'no_telp'       => 'required|string|max:25',
            'keterangan'    => 'required|string',
            'dokumen_awal'  => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        try {
            DB::beginTransaction();

            // Handle upload file jika ada
            $path = null;
            if ($request->hasFile('dokumen_awal')) {
                $file = $request->file('dokumen_awal');
                $filename = 'advokasi_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
                $path = $file->storeAs('advokasi/permohonan', $filename, 'public');
            }

            // Simpan ke Tabel Advokasi
            $advokasi = Advokasi::create([
                'nama_pemohon'  => $validated['nama_pemohon'],
                'jabatan'       => $validated['jabatan'],
                'unit_kerja_id' => $validated['unit_kerja_id'],
                'no_telp'       => $validated['no_telp'],
                'judul'         => 'Pengajuan Bantuan Hukum Baru', // Teks default sebelum diverifikasi admin
                'keterangan'    => $validated['keterangan'],
                'dokumen_awal'  => $path,
                'sifat'         => 'Biasa',
                'target'        => now()->addMonths(1),
            ]);

            DB::commit();

            // KIRIM NOTIFIKASI WHATSAPP (Dibungkus agar tidak menggagalkan proses utama)
            $this->sendFonnteNotification($advokasi);

            // PERBAIKAN: Kembali ke route yang sama dengan membawa flag 'submitted'
            // URL akan tetap /advokasi/permohonan
            return redirect()->route('advokasi.permohonan')->with('submitted', true);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Gagal simpan permohonan advokasi: " . $e->getMessage());
            return redirect()->back()->withInput()->with('error', 'Terjadi kesalahan sistem saat menyimpan data.');
        }
    }

    /**
     * Logika Pengiriman Notifikasi WhatsApp via API Fonnte
     */
    private function sendFonnteNotification($advokasi)
    {
        try {
            $token = "EsfmpsCgSdTST-pWTChz"; // API Token Fonnte Anda
            $adminPhone = "085703080984";   // Nomor Anda (Admin)
            $userPhone = $advokasi->no_telp; // Nomor Peserta

            // --- PEMBERSIHAN NOMOR PESERTA (Ubah 08 jadi 62) ---
            $userPhone = preg_replace('/[^0-9]/', '', $userPhone);
            if (str_starts_with($userPhone, '0')) {
                $userPhone = '62' . substr($userPhone, 1);
            }

            // --- PEMBERSIHAN NOMOR ADMIN (Ubah 08 jadi 62) ---
            $adminPhone = preg_replace('/[^0-9]/', '', $adminPhone);
            if (str_starts_with($adminPhone, '0')) {
                $adminPhone = '62' . substr($adminPhone, 1);
            }

            $namaUnit = $advokasi->unitKerja->nama ?? 'Unit Tidak Diketahui';

            // Pesan untuk Admin (Lengkap)
            $messageAdmin = "📢 *PERMOHONAN ADVOKASI BARU*\n\n" .
                            "Ada pengajuan bantuan hukum baru masuk:\n" .
                            "--------------------------------\n" .
                            "👤 *Nama:* {$advokasi->nama_pemohon}\n" .
                            "🎖️ *Jabatan:* {$advokasi->jabatan}\n" .
                            "🏢 *Unit:* {$namaUnit}\n" .
                            "📞 *WA:* {$advokasi->no_telp}\n" .
                            "📝 *Uraian:* _{$advokasi->keterangan}_\n" .
                            "--------------------------------\n" .
                            "Cek segera di dashboard admin.";

            // Pesan untuk Peserta (Konfirmasi)
            $messageUser = "Halo *{$advokasi->nama_pemohon}*,\n\n" .
                           "Terima kasih, permohonan bantuan hukum Anda telah kami terima.\n" .
                           "--------------------------------\n" .
                           "ID Laporan: #ADV-{$advokasi->id}\n" .
                           "Status: *Proses Verifikasi*\n" .
                           "Unit: {$namaUnit}\n" .
                           "--------------------------------\n\n" .
                           "Tim Advokasi akan segera menindaklanjuti pengajuan Anda. Harap simpan pesan ini.\n\n" .
                           "© " . date('Y') . " JDIH Basarnas";

            // Eksekusi kirim ke Admin (Timeout 5s agar user tidak menunggu lama jika API down)
            Http::withHeaders(['Authorization' => $token])->timeout(5)->post('https://api.fonnte.com/send', [
                'target' => $adminPhone,
                'message' => $messageAdmin,
            ]);

            // Eksekusi kirim ke Peserta (Timeout 5s)
            Http::withHeaders(['Authorization' => $token])->timeout(5)->post('https://api.fonnte.com/send', [
                'target' => $userPhone,
                'message' => $messageUser,
            ]);

        } catch (\Exception $e) {
            // Jika WhatsApp gagal, tetap lanjut (user tidak melihat error)
            Log::warning("Notifikasi WA Gagal (Fonnte): " . $e->getMessage());
        }
    }

    /**
     * Menampilkan dokumen terkait progres advokasi
     */
    public function viewDocument($id)
    {
        // Ambil data sub advokasi
        $sub = SubAdvokasi::findOrFail($id);

        // --- PROTEKSI ROLE OPERATOR ---
        // Jika user login dan role-nya adalah operator, blokir akses
        if (auth()->check() && auth()->user()->role === 'operator') {
            abort(403, 'Akses Ditolak: Dokumen Advokasi hanya untuk Admin.');
        }

        // Jika dokumen tidak publik dan user tidak login (Tamu)
        if (!$sub->is_public && !auth()->check()) {
            return redirect()->route('login')->with('error', 'Dokumen internal.');
        }

        // Cek apakah file benar-benar ada
        if (!$sub->document_path || !Storage::disk('public')->exists($sub->document_path)) {
            abort(404, 'File tidak ditemukan.');
        }

        $filePath = storage_path('app/public/' . $sub->document_path);
        return response()->file($filePath);
    }
}
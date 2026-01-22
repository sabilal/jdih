<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Nonperaturan;
use App\Models\Jenis;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class NonperaturanController extends Controller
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
            'created_at' => now('Asia/Jakarta'),
            'updated_at' => now('Asia/Jakarta'),
        ]);
    }

    /**
     * Tampilkan Daftar Non-Peraturan
     */
    public function index(Request $request)
    {
        $query = Nonperaturan::query();
        
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('judul', 'like', "%{$search}%")
                  ->orWhere('nomor_peraturan', 'like', "%{$search}%")
                  ->orWhere('teu', 'like', "%{$search}%");
            });
        }

        if ($request->filled('tahun')) {
            $query->whereYear('tanggal_penetapan', $request->tahun);
        }

        $nonperaturan = $query->with('jenis')
            ->orderBy('created_at', 'desc')
            ->paginate(10)
            ->withQueryString();

        $total = Nonperaturan::count();
        $berlaku = Nonperaturan::where('status', 'berlaku')->count();
        $tidakBerlaku = Nonperaturan::where('status', '!=', 'berlaku')->count();
        $evaluasi = Nonperaturan::where('status', 'berlaku')
            ->where('tanggal_penetapan', '<=', now()->subYears(5))
            ->count();

        return view('admin.nonperaturan.index', compact(
            'nonperaturan', 'total', 'berlaku', 'tidakBerlaku', 'evaluasi'
        ));
    }

    /**
     * Tampilkan Form Tambah
     */
    public function create()
    {
        $jenis = Jenis::where('peraturan', 0)->orderBy('nama')->get(); 
        // Mengarahkan ke folder nonperaturan
        return view('admin.nonperaturan.form', compact('jenis'));
    }

    /**
     * Tampilkan Form Edit
     */
    public function edit($id)
    {
        $nonperaturan = Nonperaturan::with('target')->findOrFail($id);
        $jenis = Jenis::where('peraturan', 0)->orderBy('nama')->get();
        
        // Mengarahkan ke folder nonperaturan dengan variabel $nonperaturan
        return view('admin.nonperaturan.form', compact('nonperaturan', 'jenis'));
    }

    /**
     * AJAX Search untuk modal relasi
     */
    public function search(Request $request)
    {
        $q = $request->query('q');
        $excludeId = $request->query('exclude');

        $results = Nonperaturan::where('id', '!=', $excludeId)
            ->where(function($query) use ($q) {
                $query->where('judul', 'like', "%{$q}%")
                      ->orWhere('nomor_peraturan', 'like', "%{$q}%");
            })
            ->limit(10)
            ->get(['id', 'judul', 'nomor_peraturan']);

        return response()->json($results);
    }

    /**
     * Simpan Data Baru
     */
    public function store(Request $request)
    {
        $validated = $this->validateData($request);
        $data = $validated;
        unset($data['target_id']); 

        $data['slug'] = Str::slug($request->judul, '-');
        
        if ($request->hasFile('lampiran_1_file')) {
            $data['lampiran_1'] = $request->file('lampiran_1_file')->store('lampiran', 'public');
        } elseif ($request->lampiran_mode === 'link') {
            $data['lampiran_1'] = $request->lampiran_1_link;
        }

        $nonperaturan = Nonperaturan::create($data);

        if ($request->filled('target_id')) {
            $ids = explode(',', $request->target_id);
            $nonperaturan->target()->sync($ids);
        }

        $this->logActivity("Tambah Non-Peraturan: " . Str::limit($request->judul, 40), $request);
        return redirect()->route('admin.nonperaturan.index')->with('success', 'Data berhasil disimpan');
    }

    /**
     * Update Data
     */
    public function update(Request $request, $id)
    {
        $nonperaturan = Nonperaturan::findOrFail($id);
        $validated = $this->validateData($request);
        $data = $validated;
        unset($data['target_id']);

        $data['slug'] = Str::slug($request->judul, '-');

        if ($request->hasFile('lampiran_1_file')) {
            if ($nonperaturan->lampiran_1 && Storage::disk('public')->exists($nonperaturan->lampiran_1)) {
                Storage::disk('public')->delete($nonperaturan->lampiran_1);
            }
            $data['lampiran_1'] = $request->file('lampiran_1_file')->store('lampiran', 'public');
        } elseif ($request->lampiran_mode === 'link') {
            $data['lampiran_1'] = $request->lampiran_1_link;
        }

        $nonperaturan->update($data);

        if ($request->filled('target_id')) {
            $ids = explode(',', $request->target_id);
            $nonperaturan->target()->sync($ids);
        } else {
            $nonperaturan->target()->detach();
        }

        $this->logActivity("Update Non-Peraturan: " . Str::limit($request->judul, 40), $request);
        return redirect()->route('admin.nonperaturan.index')->with('success', 'Data berhasil diperbarui');
    }

    /**
     * Hapus Data
     */
    public function destroy(Request $request, $id)
    {
        $nonperaturan = Nonperaturan::findOrFail($id);
        
        if ($nonperaturan->lampiran_1 && Storage::disk('public')->exists($nonperaturan->lampiran_1)) {
            Storage::disk('public')->delete($nonperaturan->lampiran_1);
        }

        $nonperaturan->target()->detach();
        $nonperaturan->delete();

        $this->logActivity("Hapus Non-Peraturan: " . Str::limit($nonperaturan->judul, 40), $request);
        return redirect()->route('admin.nonperaturan.index')->with('success', 'Data berhasil dihapus');
    }

    /**
     * Validasi Data
     */
    protected function validateData(Request $request)
    {
        return $request->validate([
            'tipe_dokumen'         => 'required|string',
            'judul'                => 'required|string',
            'nomor_peraturan'      => 'nullable|string',
            'jenis_id'             => 'required|exists:jenis,id',
            'status'               => 'required|string',
            'tanggal_penetapan'    => 'nullable|date',
            'tanggal_pengundangan' => 'nullable|date',
            'sumber'               => 'nullable|string',
            'teu'                  => 'nullable|string',
            'lampiran_1_file'      => 'nullable|file|mimes:pdf,docx,xlsx|max:10240',
            'lampiran_1_link'      => 'nullable|string',
            'lampiran_mode'        => 'nullable|string',
            'target_id'            => 'nullable|string',
        ]);
    }
}
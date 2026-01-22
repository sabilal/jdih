<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Advokasi;
use App\Models\SubAdvokasi;
use App\Models\UnitKerja;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class AdvokasiController extends Controller
{
    /**
     * Path folder penyimpanan absolut mengarah ke sub-folder permohonan.
     */
    private function getUploadPath()
    {
        return storage_path('app/advokasi/permohonan');
    }

    /**
     * Helper Log Aktivitas.
     */
    private function logActivity(string $activity, Request $request): void
    {
        DB::table('activity_logs')->insert([
            'user_name'  => auth()->user()->name ?? 'System',
            'activity'   => $activity,
            'ip_address' => $request->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * AKSES DOKUMEN: Menampilkan file secara aman dari folder permohonan.
     */
    public function showFile($id)
    {
        $adv = Advokasi::findOrFail($id);

        if (!$adv->dokumen_awal) {
            abort(404, "Dokumen tidak ditemukan di database.");
        }

        $fileName = basename($adv->dokumen_awal);
        $fullPath = $this->getUploadPath() . '/' . $fileName;

        if (!File::exists($fullPath)) {
            abort(404, "File fisik tidak ditemukan di folder permohonan.");
        }

        return Response::file($fullPath, [
            'Content-Type' => File::mimeType($fullPath),
            'Content-Disposition' => 'inline; filename="' . $fileName . '"'
        ]);
    }

    public function index(Request $request): View|RedirectResponse
    {
        if ($request->has('reset')) {
            return redirect()->route('admin.advokasi.index');
        }

        $tahun = $request->get('tahun', date('Y'));
        $isAllYear = ($tahun === 'all');

        $advokasiQuery = Advokasi::with(['unitKerja', 'subAdvokasi'])->orderBy('created_at', 'desc');

        if (!$isAllYear) {
            $advokasiQuery->whereYear('target', $tahun);
        }

        $advokasiQuery->when($request->search, function ($q, $search) {
            return $q->where(function ($subQ) use ($search) {
                $subQ->where('judul', 'like', "%{$search}%")
                     ->orWhere('nama_pemohon', 'like', "%{$search}%");
            });
        });

        $advokasiQuery->when($request->unit_kerja_id, function ($q, $unitId) {
            return $q->where('unit_kerja_id', $unitId);
        });

        $advokasi = $advokasiQuery->paginate(10)->withQueryString();
        session(['advokasi_last_list_url' => url()->full()]);

        // Statistik
        $currentIds = $advokasi->pluck('id');
        $subStatsData = SubAdvokasi::whereIn('advokasi_id', $currentIds)->get();
        $advokasiStats = $subStatsData->groupBy('advokasi_id')->map(function ($subs) {
            $total = $subs->count();
            $selesai = $subs->where('status', 'Selesai')->count();
            return [
                'total' => $total,
                'selesai' => $selesai,
                'persen_selesai' => $total > 0 ? ($selesai / $total) * 100 : 0,
                'total_anggaran' => $subs->sum('anggaran'),
                'anggaran_selesai' => $subs->where('status', 'Selesai')->sum('anggaran'),
            ];
        });

        $unitKerja = UnitKerja::orderBy('nama')->get();
        $tahunTersedia = Advokasi::whereNotNull('target')->selectRaw('YEAR(target) as tahun')->distinct()->orderByDesc('tahun')->pluck('tahun')->toArray();

        return view('admin.advokasi.index', compact('advokasi', 'unitKerja', 'tahun', 'isAllYear', 'tahunTersedia', 'advokasiStats'));
    }

    public function create(): View
    {
        $unitKerja = UnitKerja::orderBy('nama')->get();
        return view('admin.advokasi.create', compact('unitKerja'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateAdvokasi($request);

        try {
            DB::beginTransaction();
            $advokasi = Advokasi::create($validated);

            if ($request->hasFile('dokumen_awal')) {
                $file = $request->file('dokumen_awal');
                $uploadPath = $this->getUploadPath();
                
                $namaBaru = "adv-{$advokasi->id}_" . Str::slug($advokasi->nama_pemohon) . "_" . Str::slug($advokasi->jabatan) . "_" . time() . "." . $file->getClientOriginalExtension();

                if (!File::isDirectory($uploadPath)) {
                    File::makeDirectory($uploadPath, 0775, true, true);
                }

                $file->move($uploadPath, $namaBaru);
                $advokasi->update(['dokumen_awal' => $namaBaru]);
            }

            DB::commit();
            $this->logActivity("Tambah Advokasi: " . $advokasi->judul, $request);
            return redirect(session('advokasi_last_list_url', route('admin.advokasi.index')))->with('success', 'Data berhasil disimpan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Gagal: ' . $e->getMessage());
        }
    }

    public function edit(Advokasi $advokasi): View
    {
        $unitKerja = UnitKerja::orderBy('nama')->get();
        return view('admin.advokasi.edit', compact('unitKerja', 'advokasi'));
    }

    public function update(Request $request, Advokasi $advokasi): RedirectResponse
    {
        $validated = $this->validateAdvokasi($request);

        try {
            DB::beginTransaction();
            $uploadPath = $this->getUploadPath();

            if ($request->hasFile('dokumen_awal')) {
                // Hapus file lama dari folder permohonan jika ada
                if ($advokasi->dokumen_awal && File::exists($uploadPath . '/' . $advokasi->dokumen_awal)) {
                    File::delete($uploadPath . '/' . $advokasi->dokumen_awal);
                }

                $file = $request->file('dokumen_awal');
                $namaBaru = "adv-{$advokasi->id}_" . Str::slug($request->nama_pemohon) . "_" . Str::slug($request->jabatan) . "_" . time() . "." . $file->getClientOriginalExtension();
                
                if (!File::isDirectory($uploadPath)) {
                    File::makeDirectory($uploadPath, 0775, true, true);
                }

                $file->move($uploadPath, $namaBaru);
                $validated['dokumen_awal'] = $namaBaru;
            }

            $advokasi->update($validated);
            DB::commit();
            $this->logActivity("Update Advokasi: " . $advokasi->judul, $request);
            return redirect(session('advokasi_last_list_url', route('admin.advokasi.index')))->with('success', 'Data diperbarui.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->withInput()->with('error', 'Gagal: ' . $e->getMessage());
        }
    }

    public function destroy(Request $request, Advokasi $advokasi): RedirectResponse
    {
        $judul = $advokasi->judul;
        $uploadPath = $this->getUploadPath();

        DB::transaction(function () use ($advokasi, $uploadPath) {
            if ($advokasi->dokumen_awal && File::exists($uploadPath . '/' . $advokasi->dokumen_awal)) {
                File::delete($uploadPath . '/' . $advokasi->dokumen_awal);
            }
            $advokasi->delete();
        });

        $this->logActivity("Hapus Advokasi: " . $judul, $request);
        return redirect(session('advokasi_last_list_url', route('admin.advokasi.index')))->with('success', 'Data dihapus.');
    }

    protected function validateAdvokasi(Request $request): array
    {
        return $request->validate([
            'judul' => 'required|string|max:255',
            'nama_pemohon' => 'required|string|max:255',
            'jabatan' => 'nullable|string|max:255',
            'unit_kerja_id' => 'required|exists:unit_kerja,id',
            'no_telp' => 'nullable|string|max:25',
            'sifat' => ['required', 'string', Rule::in(['Sangat Rahasia', 'Rahasia', 'Terbatas', 'Biasa', 'Tidak Dilanjutkan'])],
            'target' => 'nullable|date',
            'keterangan' => 'nullable|string',
            'dokumen_awal' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);
    }
}
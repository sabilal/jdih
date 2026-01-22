<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubAdvokasi;
use App\Models\Advokasi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SubadvokasiController extends Controller
{
    /**
     * Path folder penyimpanan absolut.
     */
    private function getUploadPath()
    {
        return storage_path('app/subadvokasi');
    }

    /**
     * AKSES DOKUMEN: Menampilkan file secara aman dengan pengecekan Role & Status Public.
     */
    public function showAdvokasi($id)
    {
        $sub = SubAdvokasi::findOrFail($id);

        // LOGIKA 1: Jika dokumen statusnya PUBLIC, siapapun boleh lihat
        if ($sub->is_public) {
            return $this->serveFile($sub->document_path);
        }

        // LOGIKA 2: Jika dokumen PRIVATE, wajib login
        if (!auth()->check()) {
            return redirect()->route('login')->with('error', 'Dokumen internal. Silakan login.');
        }

        // LOGIKA 3: Jika dokumen PRIVATE dan user adalah OPERATOR, blokir akses
        if (auth()->user()->role === 'operator') {
            abort(403, 'Maaf, Anda tidak memiliki izin untuk mengakses dokumen internal Advokasi.');
        }

        // LOGIKA 4: Admin & Superadmin lolos pengecekan di atas
        return $this->serveFile($sub->document_path);
    }

    /**
     * Fungsi Helper untuk mengirim file ke browser
     */
    private function serveFile($path)
    {
        $fileName = basename($path);
        $fullPath = $this->getUploadPath() . '/' . $fileName;

        if (!File::exists($fullPath)) {
            abort(404, "File fisik tidak ditemukan di server.");
        }

        return Response::file($fullPath, [
            'Content-Type' => File::mimeType($fullPath),
            'Content-Disposition' => 'inline; filename="' . $fileName . '"'
        ]);
    }

    public function index(): View
    {
        $subadvokasis = SubAdvokasi::with('advokasi')->ordered()->paginate(10);
        return view('admin.subadvokasi.index', compact('subadvokasis'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $parentId = $request->query('parent_id');
        if (!$parentId) {
            return redirect()->route('admin.advokasi.index')->with('error', 'Pilih Program Advokasi terlebih dahulu.');
        }
        $selectedAdvokasi = Advokasi::findOrFail($parentId);
        return view('admin.subadvokasi.form', compact('selectedAdvokasi'));
    }

    /**
     * SIMPAN DATA & FILE
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'judul'         => 'required|string|max:255',
            'anggaran'      => 'nullable|integer',
            'status'        => 'required|string|max:255',
            'tanggal'       => 'required|date',
            'document_path' => 'required|file|mimes:pdf,doc,docx,xls,xlsx|max:10240',
            'advokasi_id'   => 'required|exists:advokasi,id',
            'access_level'  => 'required|in:public,private',
        ]);

        try {
            $parent = Advokasi::findOrFail($request->advokasi_id);
            $file = $request->file('document_path');
            $uploadPath = $this->getUploadPath();

            $namaBaru = SubAdvokasi::generateCustomFileName(
                $request->judul, 
                $parent->judul, 
                $file->getClientOriginalExtension()
            );

            if (!File::isDirectory($uploadPath)) {
                File::makeDirectory($uploadPath, 0775, true, true);
            }

            $file->move($uploadPath, $namaBaru);

            $subadvokasi = SubAdvokasi::create([
                'judul'         => $request->judul,
                'anggaran'      => $request->anggaran,
                'status'        => $request->status,
                'tanggal'       => $request->tanggal,
                'keterangan'    => $request->keterangan,
                'advokasi_id'   => $request->advokasi_id,
                'document_path' => $namaBaru,
                'is_public'     => ($request->access_level === 'public'),
            ]);

            $this->logActivity("Tambah Tahapan Advokasi: {$subadvokasi->judul}", $request);
            return redirect($this->getRedirectUrl($subadvokasi->advokasi_id))->with('success', 'Data berhasil disimpan.');

        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menyimpan data: ' . $e->getMessage());
        }
    }

    public function edit(SubAdvokasi $subadvokasi): View
    {
        $selectedAdvokasi = $subadvokasi->advokasi;
        return view('admin.subadvokasi.form', compact('subadvokasi', 'selectedAdvokasi'));
    }

    /**
     * UPDATE DATA & SYNC FILE
     */
    public function update(Request $request, SubAdvokasi $subadvokasi): RedirectResponse
    {
        $request->validate([
            'judul'         => 'required|string|max:255',
            'advokasi_id'   => 'required|exists:advokasi,id',
            'access_level'  => 'required|in:public,private',
            'document_path' => 'nullable|file|mimes:pdf,doc,docx,xls,xlsx|max:10240',
        ]);

        try {
            $parent = Advokasi::findOrFail($request->advokasi_id);
            $uploadPath = $this->getUploadPath();
            $oldFileName = basename($subadvokasi->document_path);

            if ($request->hasFile('document_path')) {
                if (File::exists($uploadPath . '/' . $oldFileName)) { 
                    File::delete($uploadPath . '/' . $oldFileName); 
                }

                $file = $request->file('document_path');
                $namaBaru = SubAdvokasi::generateCustomFileName($request->judul, $parent->judul, $file->getClientOriginalExtension());
                $file->move($uploadPath, $namaBaru);
                $subadvokasi->document_path = $namaBaru;
            } 
            else {
                $ext = pathinfo($oldFileName, PATHINFO_EXTENSION);
                $namaBaru = SubAdvokasi::generateCustomFileName($request->judul, $parent->judul, $ext);
                $fullPathLama = $uploadPath . '/' . $oldFileName;
                $fullPathBaru = $uploadPath . '/' . $namaBaru;

                if (File::exists($fullPathLama) && $oldFileName !== $namaBaru) {
                    File::move($fullPathLama, $fullPathBaru);
                    $subadvokasi->document_path = $namaBaru;
                }
            }

            $subadvokasi->update([
                'judul'         => $request->judul,
                'anggaran'      => $request->anggaran,
                'status'        => $request->status,
                'tanggal'       => $request->tanggal,
                'keterangan'    => $request->keterangan,
                'advokasi_id'   => $request->advokasi_id,
                'is_public'     => ($request->access_level === 'public'),
                'document_path' => $subadvokasi->document_path,
            ]);

            $this->logActivity("Update Tahapan Advokasi: {$subadvokasi->judul}", $request);
            return redirect($this->getRedirectUrl($subadvokasi->advokasi_id))->with('success', 'Data berhasil diperbarui.');

        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui data: ' . $e->getMessage());
        }
    }

    public function destroy(Request $request, SubAdvokasi $subadvokasi): RedirectResponse
    {
        $parentId = $subadvokasi->advokasi_id;
        $fullPath = $this->getUploadPath() . '/' . basename($subadvokasi->document_path);

        if (File::exists($fullPath)) { File::delete($fullPath); }
        
        $subadvokasi->delete();
        $this->logActivity("Hapus Tahapan Advokasi: {$subadvokasi->judul}", $request);
        return redirect($this->getRedirectUrl($parentId))->with('success', 'Data berhasil dihapus.');
    }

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

    private function getRedirectUrl(int $parentId): string
    {
        return session('advokasi_last_list_url', route('admin.advokasi.show', $parentId));
    }
}
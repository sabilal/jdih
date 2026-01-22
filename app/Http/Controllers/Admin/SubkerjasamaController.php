<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubKerjasama;
use App\Models\Kerjasama;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SubkerjasamaController extends Controller
{
    /**
     * Path folder penyimpanan absolut.
     */
    private function getUploadPath()
    {
        return storage_path('app/subkerjasama');
    }

    /**
     * AKSES DOKUMEN: Menampilkan file secara aman.
     */
    public function showKerjasama($id)
    {
        $sub = SubKerjasama::findOrFail($id);

        if (!$sub->is_public && !auth()->check()) {
            return redirect()->route('login')->with('error', 'Silakan login untuk akses dokumen.');
        }

        $fileName = basename($sub->document_path);
        $fullPath = $this->getUploadPath() . '/' . $fileName;

        if (!File::exists($fullPath)) {
            abort(404, "File fisik tidak ditemukan.");
        }

        return Response::file($fullPath, [
            'Content-Type' => File::mimeType($fullPath),
            'Content-Disposition' => 'inline; filename="' . $fileName . '"'
        ]);
    }

    public function index(): View
    {
        $subkerjasamas = SubKerjasama::with('kerjasama')->ordered()->paginate(10);
        return view('admin.subkerjasama.index', compact('subkerjasamas'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $parentId = $request->query('parent_id');
        if (!$parentId) {
            return redirect()->route('admin.kerjasama.index')->with('error', 'Pilih Program Kerjasama terlebih dahulu.');
        }
        $selectedKerjasama = Kerjasama::findOrFail($parentId);
        return view('admin.subkerjasama.form', compact('selectedKerjasama'));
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
            'kerjasama_id'  => 'required|exists:kerjasama,id', // Menggunakan kerjasama_id
            'access_level'  => 'required|in:public,private',
        ]);

        try {
            $parent = Kerjasama::findOrFail($request->kerjasama_id);
            $file = $request->file('document_path');
            $uploadPath = $this->getUploadPath();

            // Panggil fungsi penamaan dari Model
            $namaBaru = SubKerjasama::generateCustomFileName(
                $request->judul, 
                $parent->judul, 
                $file->getClientOriginalExtension()
            );

            if (!File::isDirectory($uploadPath)) {
                File::makeDirectory($uploadPath, 0775, true, true);
            }

            // Simpan fisik file
            $file->move($uploadPath, $namaBaru);

            // Simpan record ke database
            $subkerjasama = SubKerjasama::create([
                'judul'         => $request->judul,
                'anggaran'      => $request->anggaran,
                'status'        => $request->status,
                'tanggal'       => $request->tanggal,
                'keterangan'    => $request->keterangan,
                'kerjasama_id'  => $request->kerjasama_id, // Menggunakan kerjasama_id
                'document_path' => $namaBaru,
                'is_public'     => ($request->access_level === 'public'),
            ]);

            $this->logActivity("Tambah Tahapan Kerjasama: {$subkerjasama->judul}", $request);
            return redirect($this->getRedirectUrl($subkerjasama->kerjasama_id))->with('success', 'Data berhasil disimpan.');

        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal menyimpan data: ' . $e->getMessage());
        }
    }

    public function edit(SubKerjasama $subkerjasama): View
    {
        $selectedKerjasama = $subkerjasama->kerjasama;
        return view('admin.subkerjasama.form', compact('subkerjasama', 'selectedKerjasama'));
    }

    /**
     * UPDATE DATA & SYNC FILE
     */
    public function update(Request $request, SubKerjasama $subkerjasama): RedirectResponse
    {
        $request->validate([
            'judul'         => 'required|string|max:255',
            'kerjasama_id'  => 'required|exists:kerjasama,id',
            'access_level'  => 'required|in:public,private',
            'document_path' => 'nullable|file|mimes:pdf,doc,docx,xls,xlsx|max:10240',
        ]);

        try {
            $parent = Kerjasama::findOrFail($request->kerjasama_id);
            $uploadPath = $this->getUploadPath();
            $oldFileName = basename($subkerjasama->document_path);

            if ($request->hasFile('document_path')) {
                // Hapus file lama jika ada file baru yang diupload
                if (File::exists($uploadPath . '/' . $oldFileName)) { 
                    File::delete($uploadPath . '/' . $oldFileName); 
                }

                $file = $request->file('document_path');
                $namaBaru = SubKerjasama::generateCustomFileName($request->judul, $parent->judul, $file->getClientOriginalExtension());
                $file->move($uploadPath, $namaBaru);
                $subkerjasama->document_path = $namaBaru;
            } 
            elseif ($subkerjasama->document_path) {
                // Rename file jika judul berubah tapi file tidak diupload ulang
                $ext = pathinfo($oldFileName, PATHINFO_EXTENSION);
                $namaBaru = SubKerjasama::generateCustomFileName($request->judul, $parent->judul, $ext);
                $fullPathLama = $uploadPath . '/' . $oldFileName;
                $fullPathBaru = $uploadPath . '/' . $namaBaru;

                if (File::exists($fullPathLama) && $oldFileName !== $namaBaru) {
                    File::move($fullPathLama, $fullPathBaru);
                    $subkerjasama->document_path = $namaBaru;
                }
            }

            $subkerjasama->update([
                'judul'         => $request->judul,
                'anggaran'      => $request->anggaran,
                'status'        => $request->status,
                'tanggal'       => $request->tanggal,
                'keterangan'    => $request->keterangan,
                'kerjasama_id'  => $request->kerjasama_id,
                'is_public'     => ($request->access_level === 'public'),
                'document_path' => $subkerjasama->document_path,
            ]);

            $this->logActivity("Update Tahapan Kerjasama: {$subkerjasama->judul}", $request);
            return redirect($this->getRedirectUrl($subkerjasama->kerjasama_id))->with('success', 'Data berhasil diperbarui.');

        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal memperbarui data: ' . $e->getMessage());
        }
    }

    public function destroy(Request $request, SubKerjasama $subkerjasama): RedirectResponse
    {
        $parentId = $subkerjasama->kerjasama_id;
        $fullPath = $this->getUploadPath() . '/' . basename($subkerjasama->document_path);

        if (File::exists($fullPath)) { File::delete($fullPath); }
        
        $subkerjasama->delete();
        $this->logActivity("Hapus Tahapan Kerjasama: {$subkerjasama->judul}", $request);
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
        return session('kerjasama_last_list_url', route('admin.kerjasama.show', $parentId));
    }
}
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SubProsun;
use App\Models\Prosun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SubprosunController extends Controller
{
    /**
     * Path folder penyimpanan.
     * Menggunakan storage_path agar Laravel otomatis mendeteksi lokasi folder app yang benar.
     */
    private function getUploadPath()
    {
        return storage_path('app/subprosun');
    }

    /**
     * AKSES DOKUMEN: Menampilkan file dari folder private.
     * URL: /dokumen/subprosun/{id}
     */
    public function showProsun($id)
    {
        $subprosun = SubProsun::findOrFail($id);

        // Jika dokumen PRIVATE dan user BELUM LOGIN, arahkan ke login.
        if (!$subprosun->is_public && !auth()->check()) {
            return redirect()->route('login')->with('error', 'Dokumen rahasia. Silakan login.');
        }

        $fileName = basename($subprosun->document_path);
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
        $subprosuns = SubProsun::with('prosun')->ordered()->paginate(10);
        return view('admin.subprosun.index', compact('subprosuns'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $parentId = $request->query('parent_id');
        if (!$parentId) {
            return redirect()->route('admin.prosun.index')->with('error', 'Pilih Program Prosun dahulu.');
        }
        $selectedProsun = Prosun::findOrFail($parentId);
        return view('admin.subprosun.form', compact('selectedProsun'));
    }

    /**
     * SIMPAN DATA & FILE
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'judul'         => 'required|string|max:255',
            'prosuns_id'    => 'required|exists:prosuns,id',
            'document_path' => 'required|file|mimes:pdf,doc,docx,xls,xlsx|max:10240',
            'access_level'  => 'required|in:public,private',
            'tanggal'       => 'required|date',
        ]);

        $parent = Prosun::findOrFail($request->prosuns_id);
        $file = $request->file('document_path');
        $uploadPath = $this->getUploadPath();

        // Nama file rapi dengan timestamp
        $namaBaru = SubProsun::generateCustomFileName($request->judul, $parent->judul, $file->getClientOriginalExtension());

        if (!File::isDirectory($uploadPath)) {
            File::makeDirectory($uploadPath, 0775, true, true);
        }

        // Simpan File
        $file->move($uploadPath, $namaBaru);

        $subprosun = SubProsun::create([
            'judul'         => $request->judul,
            'prosuns_id'    => $request->prosuns_id,
            'anggaran'      => $request->anggaran,
            'status'        => $request->status,
            'tanggal'       => $request->tanggal,
            'keterangan'    => $request->keterangan,
            'document_path' => $namaBaru, // Hanya simpan nama file
            'is_public'     => ($request->access_level === 'public'),
        ]);

        $this->logActivity("Tambah Tahapan Prosun: {$subprosun->judul}", $request);
        return redirect($this->getRedirectUrl($subprosun->prosuns_id))->with('success', 'Data Berhasil Disimpan.');
    }

    public function edit(SubProsun $subprosun): View
    {
        $selectedProsun = $subprosun->prosun;
        return view('admin.subprosun.form', compact('subprosun', 'selectedProsun'));
    }

    /**
     * UPDATE DATA & SYNC FILE
     */
    public function update(Request $request, SubProsun $subprosun): RedirectResponse
    {
        $request->validate([
            'judul'         => 'required|string|max:255',
            'prosuns_id'    => 'required|exists:prosuns,id',
            'access_level'  => 'required|in:public,private',
            'document_path' => 'nullable|file|mimes:pdf,doc,docx,xls,xlsx|max:10240',
        ]);

        $parent = Prosun::findOrFail($request->prosuns_id);
        $uploadPath = $this->getUploadPath();
        $oldFileName = basename($subprosun->document_path);
        $fullPathLama = $uploadPath . '/' . $oldFileName;

        if ($request->hasFile('document_path')) {
            if (File::exists($fullPathLama)) { File::delete($fullPathLama); }

            $file = $request->file('document_path');
            $namaBaru = SubProsun::generateCustomFileName($request->judul, $parent->judul, $file->getClientOriginalExtension());
            $file->move($uploadPath, $namaBaru);
            $subprosun->document_path = $namaBaru;
        } 
        elseif ($subprosun->document_path) {
            $ext = pathinfo($oldFileName, PATHINFO_EXTENSION);
            $namaBaru = SubProsun::generateCustomFileName($request->judul, $parent->judul, $ext);
            $fullPathBaru = $uploadPath . '/' . $namaBaru;

            if (File::exists($fullPathLama) && $fullPathLama !== $fullPathBaru) {
                File::move($fullPathLama, $fullPathBaru);
                $subprosun->document_path = $namaBaru;
            }
        }

        $subprosun->update([
            'judul'         => $request->judul,
            'prosuns_id'    => $request->prosuns_id,
            'anggaran'      => $request->anggaran,
            'status'        => $request->status,
            'tanggal'       => $request->tanggal,
            'keterangan'    => $request->keterangan,
            'is_public'     => ($request->access_level === 'public'),
            'document_path' => $subprosun->document_path,
        ]);

        $this->logActivity("Update Tahapan Prosun: {$subprosun->judul}", $request);
        return redirect($this->getRedirectUrl($subprosun->prosuns_id))->with('success', 'Data Berhasil Diperbarui.');
    }

    public function destroy(Request $request, SubProsun $subprosun): RedirectResponse
    {
        $judul = $subprosun->judul;
        $parentId = $subprosun->prosuns_id;
        $fullPath = $this->getUploadPath() . '/' . basename($subprosun->document_path);

        if (File::exists($fullPath)) { File::delete($fullPath); }
        
        $subprosun->delete();
        $this->logActivity("Hapus Tahapan Prosun: $judul", $request);
        return redirect($this->getRedirectUrl($parentId))->with('success', 'Data Berhasil Dihapus.');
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
        return session('prosun_last_list_url', route('admin.prosun.show', $parentId));
    }
}
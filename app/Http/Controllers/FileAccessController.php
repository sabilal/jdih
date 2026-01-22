<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class FileAccessController extends Controller
{
    /**
     * Akses Dokumen Prosun
     */
    public function showProsun($id)
    {
        return $this->handleAccess('subprosun', $id);
    }

    /**
     * Akses Dokumen Advokasi
     */
    public function showAdvokasi($id)
    {
        return $this->handleAccess('subadvokasi', $id);
    }

    /**
     * Akses Dokumen Kerjasama
     */
    public function showKerjasama($id)
    {
        return $this->handleAccess('subkerjasama', $id);
    }

    /**
     * Logika Utama Akses File
     */
    private function handleAccess($table, $id)
    {
        // 1. Ambil data dari database
        $data = DB::table($table)->where('id', $id)->first();

        // 2. Jika ID tidak ditemukan
        if (!$data) {
            abort(404, "Data dokumen dengan ID $id tidak ditemukan di tabel $table.");
        }

        // 3. Bersihkan path (Buang folder 'public/' atau 'dokumen/' jika ada di DB)
        $fileName = basename($data->document_path);
        
        // 4. Tentukan lokasi fisik (storage/app/{nama_tabel}/{nama_file})
        $fullPath = storage_path("app/$table/$fileName");

        // 5. Cek apakah file benar-benar ada di folder
        if (!file_exists($fullPath)) {
            abort(404, "File fisik tidak ditemukan di server. Pastikan file ada di folder: storage/app/$table/");
        }

        // 6. CEK IZIN AKSES
        // Jika dokumen publik (is_public = 1) ATAU User sudah login (Auth::check())
        if ($data->is_public == 1 || Auth::check()) {
            return response()->file($fullPath, [
                'Content-Disposition' => 'inline; filename="' . $fileName . '"'
            ]);
        }

        // 7. Jika Terkunci (Private & Belum Login)
        // Redirect ke halaman login dengan pesan yang bagus
        return redirect()->route('login')->with('error', 'Dokumen ini bersifat rahasia. Silakan login untuk melihat dokumen.');
    }
}
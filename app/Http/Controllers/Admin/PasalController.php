<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pasal;
use App\Models\DokumenHukum;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class PasalController extends Controller
{
    /**
     * Helper untuk mencatat log aktivitas ke database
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

    /**
     * Simpan Pasal baru ke database (Dipanggil via Fetch API dari Modal Create).
     */
    public function store(Request $request)
    {
        // 1. Validasi Input
        $validator = Validator::make($request->all(), [
            'dokumen_hukum_id' => 'required|exists:dokumen_hukum,id',
            'nomor' => 'required|string|max:100',
            'isi' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi Gagal.',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // 2. Buat Pasal
            $pasal = Pasal::create($validator->validated());
            
            // CATAT LOG
            $this->logActivity("Menambah Pasal " . $request->nomor . " pada Dokumen ID: " . $request->dokumen_hukum_id, $request);

            // 3. Respon Sukses (JSON)
            return response()->json([
                'message' => 'Pasal berhasil ditambahkan.',
                'pasal' => $pasal
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Terjadi kesalahan saat menyimpan pasal.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Perbarui Pasal di database (Dipanggil via Fetch API dari Modal Edit).
     */
    public function update(Request $request, string $id) 
    {
        // 1. Validasi Input
        $validator = Validator::make($request->all(), [
            'nomor' => 'required|string|max:100',
            'isi' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi Gagal.',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            // 2. Cari Pasal secara manual
            $pasal = Pasal::findOrFail($id);
            
            // 3. Perbarui Pasal
            $pasal->update($validator->validated());

            // CATAT LOG
            $this->logActivity("Memperbarui Isi Pasal " . $request->nomor . " (ID Pasal: " . $id . ")", $request);

            // 4. Respon Sukses (JSON)
            return response()->json([
                'message' => 'Pasal berhasil diperbarui.',
                'pasal' => $pasal
            ], 200);

        } catch (ModelNotFoundException $e) {
             return response()->json([
                'message' => 'Gagal update: Pasal tidak ditemukan (ID ' . $id . ').'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Terjadi kesalahan saat memperbarui pasal.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Hapus Pasal dari database (Dipanggil via Fetch API dari Modal Delete).
     */
    public function destroy(Request $request, string $id) 
    {
        try {
            // 1. Cari Pasal secara manual
            $pasal = Pasal::findOrFail($id);
            $nomorPasal = $pasal->nomor;
            $dokumenId = $pasal->dokumen_hukum_id;

            // 2. Hapus Pasal
            $pasal->delete();

            // CATAT LOG
            $this->logActivity("Menghapus Pasal " . $nomorPasal . " pada Dokumen ID: " . $dokumenId, $request);

            // 3. Respon Sukses (JSON)
            return response()->json([
                'message' => 'Pasal berhasil dihapus.'
            ], 200);

        } catch (ModelNotFoundException $e) {
            return response()->json([
                'message' => 'Gagal hapus: Pasal tidak ditemukan (ID ' . $id . ').'
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Terjadi kesalahan saat menghapus pasal.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function create(DokumenHukum $peraturan) {
        return redirect()->route('admin.peraturan.edit', $peraturan->id)->with(['tab' => 'pasal']);
    }

    public function edit(Pasal $pasal) {
        return redirect()->route('admin.peraturan.edit', $pasal->dokumen_hukum_id)->with(['tab' => 'pasal', 'edit_pasal_id' => $pasal->dokumen_hukum_id]);
    }

    public function index() { /* Jika dibutuhkan */ }
    public function show(Pasal $pasal) { /* Jika dibutuhkan */ }
}
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Resources\Api\ProdukHukumResource;

class ProdukHukumController extends Controller
{
    /**
     * Mengambil SEMUA daftar produk hukum sekaligus
     */
    public function index(Request $request)
    {
        try {
            $query = DB::table('dokumen_hukum')
                ->where('status', 'Berlaku');

            // Tetap berikan fitur filter jika ingin mencari data tertentu
            if ($request->filled('tahun')) {
                $query->whereYear('tanggal_penetapan', $request->get('tahun'));
            }

            if ($request->filled('cari')) {
                $query->where('judul', 'like', '%' . $request->get('cari') . '%');
            }

            // GANTI .paginate() MENJADI .get() UNTUK TARIK SEMUA DATA
            $produk = $query->orderBy('id', 'desc')->get();

            // Mengirim data ke Resource tanpa meta pagination
            return ProdukHukumResource::collection($produk);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $dokumen = DB::table('dokumen_hukum')->where('id', $id)->first();

            if (!$dokumen) {
                return response()->json(['status' => 'error', 'message' => 'Data tidak ditemukan'], 404);
            }

            return new ProdukHukumResource($dokumen);

        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }
}
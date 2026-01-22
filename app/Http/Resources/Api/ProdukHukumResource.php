<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Carbon\Carbon;

class ProdukHukumResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                => $this->id,
            'judul'             => $this->judul,
            'teu'               => $this->teu,
            'nomor'             => $this->nomor_peraturan,
            'jenis_id'          => $this->jenis_id,
            'singkatan'         => $this->singkatan,
            'tanggal_penetapan' => $this->tanggal_penetapan,
            // Cara aman ambil tahun dari string tanggal
            'tahun'             => $this->tanggal_penetapan ? date('Y', strtotime($this->tanggal_penetapan)) : null,
            'sumber'            => $this->sumber,
            'subjek'            => $this->subjek,
            'status'            => $this->status,
            'bahasa'            => $this->bahasa ?? 'Indonesia',
            'bidang_hukum'      => $this->bidang_hukum,
            'slug'              => $this->slug,
            'link_file'         => $this->lampiran_1 ? asset('storage/' . $this->lampiran_1) : null,
            
            // PERBAIKAN DI SINI: Gunakan Carbon::parse agar string created_at bisa diformat
            'tanggal_index'     => $this->created_at ? Carbon::parse($this->created_at)->format('Y-m-d H:i:s') : null,
        ];
    }
}
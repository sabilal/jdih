<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DokumenHukum extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang digunakan di database bos
     */
    protected $table = 'dokumen_hukum';

    /**
     * Kolom yang boleh diisi (Mass Assignable)
     * Saya sesuaikan dengan struktur database yang bos kirim
     */
    protected $fillable = [
        'tipe_dokumen',
        'judul',
        'teu',
        'nomor_panggil',
        'nomor_peraturan',
        'jenis_id',
        'singkatan',
        'cetakan',
        'penerbit',
        'tanggal_penetapan',
        'tanggal_pengundangan',
        'deskripsi',
        'sumber',
        'subjek',
        'isbn',
        'status',
        'bahasa',
        'lokasi',
        'bidang_hukum',
        'nomor_induk_buku',
        'lampiran_1',
        'lampiran_2',
        'keterangan',
        'slug'
    ];

    /**
     * Konversi tipe data otomatis
     */
    protected $casts = [
        'tanggal_penetapan' => 'date',
        'tanggal_pengundangan' => 'date',
        'jenis_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Relasi ke Tabel Jenis (Jika ada)
     */
    public function jenis()
    {
        return $this->belongsTo(Jenis::class, 'jenis_id');
    }

    /**
     * Relasi ke Tabel Pasal/Ayat
     * Sesuai konsep kita: Satu dokumen memiliki banyak record pasal/ayat
     */
    public function pasals()
    {
        return $this->hasMany(PasalDokumen::class, 'dokumen_hukum_id');
    }
}
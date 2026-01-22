<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Kerjasama extends Model
{
    use HasFactory;

    /**
     * Nama tabel sesuai database.
     */
    protected $table = 'kerjasama';

    /**
     * PERBAIKAN: Timestamps diaktifkan kembali.
     * Pastikan kolom created_at dan updated_at sudah ada di database melalui SQL ALTER sebelumnya.
     */
    public $timestamps = true; 

    /**
     * Kolom yang boleh diisi (Mass Assignment).
     */
    protected $fillable = [
        'judul',
        'nomor',
        'unit_kerja_id',
        'pihak_luar',
        'jenis', 
        'tanggal_berlaku', 
        'tanggal_berakhir', 
        'keterangan',
        'dokumen', // Sekarang menyimpan URL/Link String (Bukan path file)
        'status',  // Berlaku, Tidak Berlaku, Selesai
    ];

    /**
     * Konversi tipe data otomatis.
     */
    protected $casts = [
        'tanggal_berlaku' => 'date',
        'tanggal_berakhir' => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELASI DATABASE
    |--------------------------------------------------------------------------
    */

    public function unitKerja(): BelongsTo
    {
        return $this->belongsTo(UnitKerja::class, 'unit_kerja_id');
    }

    public function subKerjasama(): HasMany
    {
        return $this->hasMany(SubKerjasama::class, 'kerjasama_id');
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS (Logika Tambahan)
    |--------------------------------------------------------------------------
    */

    /**
     * Memeriksa apakah status kerjasama sudah kedaluwarsa berdasarkan tanggal hari ini.
     * Bisa dipanggil di Blade dengan: $item->is_expired
     */
    public function getIsExpiredAttribute(): bool
    {
        if (!$this->tanggal_berakhir) {
            return false;
        }
        return $this->tanggal_berakhir->isPast();
    }
}
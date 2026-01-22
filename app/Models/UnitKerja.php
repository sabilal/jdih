<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UnitKerja extends Model
{
    use HasFactory;

    // Nama tabel sesuai database
    protected $table = 'unit_kerja';

    // Nonaktifkan timestamps sesuai kondisi tabel Anda
    public $timestamps = false;

    // Kolom yang boleh diisi
    protected $fillable = [
        'jenis',        // 0 = Pusat, 1 = UPT
        'nama',
        'alamat',
        'pic',
        'no_hp',
    ];

    // ------------------------------
    // Local Scopes
    // ------------------------------

    /**
     * Scope untuk memfilter hanya Unit Kerja Pusat.
     * Penggunaan di Controller: UnitKerja::pusat()->get();
     */
    public function scopePusat($query)
    {
        return $query->where('jenis', 0);
    }

    /**
     * Scope untuk memfilter hanya Unit Kerja UPT (Kantor SAR).
     * Penggunaan di Controller: UnitKerja::upt()->get();
     */
    public function scopeUpt($query)
    {
        return $query->where('jenis', 1);
    }

    // ------------------------------
    // Relasi
    // ------------------------------

    /**
     * Relasi ke Prosun
     */
    public function prosun()
    {
        return $this->hasMany(Prosun::class, 'unit_kerja_id');
    }

    /**
     * Relasi ke Dokumen Hukum (Peraturan)
     * Opsional: Tambahkan jika tabel dokumen_hukum menyimpan unit_kerja_id sebagai pemrakarsa
     */
    public function dokumenHukum()
    {
        return $this->hasMany(Peraturan::class, 'unit_kerja_id');
    }
}
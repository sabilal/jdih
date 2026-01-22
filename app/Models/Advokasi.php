<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Advokasi extends Model
{
    use HasFactory;

    /**
     * Nama tabel di database
     */
    protected $table = 'advokasi';

    /**
     * Aktifkan timestamps untuk mencatat created_at & updated_at secara otomatis
     */
    public $timestamps = true;

    /**
     * Kolom yang dapat diisi melalui mass assignment.
     * Sudah disesuaikan dengan persyaratan form ringkas.
     */
    protected $fillable = [
        'nama_pemohon',   // Nama identitas pemohon
        'jabatan',        // Jabatan pemohon
        'unit_kerja_id',  // Relasi ke Unit Kerja
        'no_telp',        // Nomor telepon/WA
        'judul',          // Judul permasalahan hukum
        'keterangan',     // Uraian masalah
        'dokumen_awal',   // File lampiran awal dari publik
        'sifat',          // Sifat dokumen (Biasa, Rahasia, dll)
        'target',         // Estimasi selesai
    ];

    /**
     * Cast tipe data kolom agar Laravel mengenalinya sebagai objek Carbon/Date
     */
    protected $casts = [
        'target'     => 'date',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELASI DATABASE
    |--------------------------------------------------------------------------
    */

    /**
     * Relasi ke Unit Kerja (Induk)
     */
    public function unitKerja(): BelongsTo
    {
        return $this->belongsTo(UnitKerja::class, 'unit_kerja_id');
    }

    /**
     * Relasi ke SubAdvokasi (Anak/Tahapan Progres)
     */
    public function subAdvokasi(): HasMany
    {
        // Pastikan foreign key di tabel subadvokasi adalah 'advokasi_id'
        return $this->hasMany(SubAdvokasi::class, 'advokasi_id');
    }
}
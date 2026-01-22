<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Monografi extends Model
{
    use HasFactory;

    // Nama tabel sesuai dengan screenshot Anda
    protected $table = 'dokumen_hukum'; 
    protected $primaryKey = 'id';
    public $timestamps = true;

    /**
     * fillable disesuaikan dengan kolom yang tersedia di tabel dokumen_hukum Anda
     */
    protected $fillable = [
        'tipe_dokumen', 
        'judul', 
        'teu', 
        'nomor_panggil', 
        'nomor_peraturan', // Tetap dimasukkan agar tidak error jika sistem memanggilnya
        'jenis_id', 
        'singkatan', 
        'cetakan',         // Digunakan untuk Cetakan / Edisi
        'penerbit', 
        'tanggal_penetapan', // Bisa digunakan sebagai Tahun/Tanggal Terbit
        'tanggal_pengundangan', 
        'deskripsi',       // Digunakan untuk Deskripsi Fisik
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
        'slug', 
        'view_count', 
        'download_count'
    ];

    protected $casts = [
        'tanggal_penetapan' => 'date', 
        'tanggal_pengundangan' => 'date',
        'created_at' => 'datetime', 
        'updated_at' => 'datetime',
        'view_count' => 'integer', 
        'download_count' => 'integer'
    ];

    /**
     * Scope Global: Memastikan model ini hanya mengambil data dengan tipe 'monografi'
     */
    protected static function booted()
    {
        static::addGlobalScope('monografiOnly', function (Builder $builder) {
            $builder->where('tipe_dokumen', 'monografi');
        });

        // Otomatis mengisi tipe_dokumen saat menyimpan data baru lewat model ini
        static::creating(function ($model) {
            $model->tipe_dokumen = 'monografi';
        });
    }

    /**
     * Relasi ke model Jenis (jika monografi memiliki kategori jenis tertentu)
     */
    public function jenis(): BelongsTo
    {
        return $this->belongsTo(Jenis::class, 'jenis_id');
    }
}
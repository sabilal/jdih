<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;

class Nonperaturan extends Model
{
    use HasFactory;

    protected $table = 'dokumen_hukum';
    protected $primaryKey = 'id';
    
    // Aktifkan timestamps jika tabel memiliki created_at/updated_at
    public $timestamps = true; 

    protected $fillable = [
        'tipe_dokumen', 'judul', 'teu', 'nomor_peraturan', 'nomor_panggil',
        'jenis_id', 'singkatan', 'cetakan', 'penerbit', 'tanggal_penetapan',
        'tanggal_pengundangan', 'deskripsi', 'sumber', 'subjek', 'isbn',
        'status', 'bahasa', 'lokasi', 'bidang_hukum', 'nomor_induk_buku',
        'lampiran_1', 'lampiran_2', 'keterangan', 'slug', 'view_count', 'download_count'
    ];

    protected $casts = [
        'tanggal_penetapan' => 'date',
        'tanggal_pengundangan' => 'date',
        // 'sumber' dihapus dari boolean karena berisi teks varchar
    ];

    /**
     * GLOBAL SCOPE
     * Secara otomatis menyaring hanya dokumen yang jenisnya 'bukan peraturan'
     */
    protected static function booted()
    {
        static::addGlobalScope('nonPeraturanOnly', function (Builder $builder) {
            $builder->whereHas('jenis', function ($q) {
                $q->where('peraturan', 0);
            });
        });

        // Event: Otomatis mengisi tipe_dokumen saat menyimpan jika belum ada
        static::creating(function ($model) {
            if (empty($model->tipe_dokumen)) {
                $model->tipe_dokumen = 'non_peraturan';
            }
        });
    }

    public function jenis()
    {
        return $this->belongsTo(Jenis::class, 'jenis_id');
    }

    // Relasi untuk fitur "Mengubah/Mencabut" dokumen lain
    public function target()
    {
        return $this->belongsToMany(Nonperaturan::class, 'peraturan_terkait', 'peraturan_id', 'target_id');
    }
}
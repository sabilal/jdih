<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Jenis extends Model
{
    protected $table = 'jenis';

    // Field yang boleh diisi massal
    protected $fillable = [
        'nama',
        'deskripsi',
        'singkatan',
        'tipe',
        'sumber',
        'peraturan',
    ];

    // Nonaktifkan timestamps karena tabel tidak ada created_at / updated_at
    public $timestamps = false;

    /**
     * Relasi ke Peraturan
     */
    public function peraturan()
    {
        return $this->hasMany(Peraturan::class, 'jenis_id');
    }
}

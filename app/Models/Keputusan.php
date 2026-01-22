<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Keputusan extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang digunakan di database.
     */
    protected $table = 'keputusan';

    /**
     * Kolom yang boleh diisi secara massal (Mass Assignment).
     */
    protected $fillable = [
        'nomor',
        'tanggal_penetapan',
        'tentang',
        'pemrakarsa',
        'link',
        'is_published',
    ];

    /**
     * Casting atribut.
     * Ini memastikan 'tanggal_penetapan' otomatis menjadi objek Carbon,
     * sehingga Anda bisa menggunakan ->format('d M Y') di file Blade.
     */
    protected $casts = [
        'tanggal_penetapan' => 'date',
        'is_published'      => 'boolean',
    ];

    /**
     * Scope untuk mengambil hanya data yang dipublikasikan (is_published = true).
     * Contoh penggunaan di Controller: Keputusan::published()->get();
     */
    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }
}
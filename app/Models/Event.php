<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Event extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang didefinisikan di database.
     */
    protected $table = 'events';

    /**
     * Atribut yang dapat diisi (Mass Assignable).
     */
    protected $fillable = [
        'nomor',
        'jenis',
        'tahun',
        'tentang',
        'slug',
        'tanggal_ditetapkan',
        'lokasi',
        'abstrak',
        'links', // Kolom JSON untuk banyak link
        'image',
        'is_published'
    ];

    /**
     * Konversi tipe data otomatis (Casting).
     * Kolom 'links' akan otomatis menjadi Array saat dipanggil di Controller/View.
     */
    protected $casts = [
        'links' => 'array',
        'tanggal_ditetapkan' => 'date',
        'is_published' => 'boolean',
    ];

    /**
     * Fungsi Boot untuk menangani logika otomatis.
     */
    protected static function boot()
    {
        parent::boot();

        // Otomatis membuat slug dari kolom 'tentang' sebelum data disimpan
        static::creating(function ($event) {
            if (empty($event->slug)) {
                $event->slug = Str::slug($event->tentang);
            }
        });
        
        // Update slug jika judul 'tentang' berubah (Opsional)
        static::updating(function ($event) {
            if ($event->isDirty('tentang')) {
                $event->slug = Str::slug($event->tentang);
            }
        });
    }

    /**
     * Scope untuk hanya mengambil event yang dipublikasikan.
     */
    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }
}
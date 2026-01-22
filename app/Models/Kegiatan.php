<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Kegiatan extends Model
{
    use HasFactory;

    /**
     * Nama tabel yang didefinisikan secara eksplisit karena nama tabelnya tunggal.
     */
    protected $table = 'kegiatan';

    /**
     * Atribut yang dapat diisi (Mass Assignment).
     * Semua kolom dari form dan database yang baru kita buat dimasukkan ke sini.
     */
    protected $fillable = [
        'nama',
        'kategori',
        'warna',
        'keterangan',
        'lokasi',
        'link_kegiatan',
        'tanggal_mulai',
        'tanggal_selesai',
        'metode',
        'penanggung_jawab',
        'status',
        'link_risalah',
        'link_bahan_rapat',
    ];

    /**
     * Casting atribut ke tipe data tertentu.
     * Sangat penting agar format datetime-local di form bisa dibaca dengan benar oleh Carbon.
     */
    protected $casts = [
        'tanggal_mulai' => 'datetime',
        'tanggal_selesai' => 'datetime',
    ];

    /**
     * Contoh Scope untuk mempermudah pemanggilan data berdasarkan status (Opsional)
     */
    public function scopeTepatWaktu($query)
    {
        return $query->where('status', 'Tepat Waktu');
    }

    /**
     * Contoh Scope untuk mempermudah pemanggilan data berdasarkan metode (Opsional)
     */
    public function scopeOnline($query)
    {
        return $query->where('metode', 'Online');
    }
}
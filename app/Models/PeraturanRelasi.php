<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\Peraturan; // <-- Pastikan Model Peraturan terimpor dengan benar

class PeraturanRelasi extends Model
{
    use HasFactory;

    // Nama tabel pivot (sudah benar)
    protected $table = 'peraturan_relasi';

    // Jika Anda yakin kolom created_at/updated_at diurus manual (seperti di Controller):
    // public $timestamps = false; 
    // (Jika kolom ada di DB dan tidak diurus, biarkan defaultnya true)

    protected $fillable = [
        'peraturan_id', // ID Peraturan Asal
        'target_id',    // ID Peraturan Target
        'keterangan',   // Aksi: 'mencabut' atau 'mengubah'
        'status',       // Status Target: 'dicabut' atau 'diubah'
        'tanggal',
        'created_at',   // Tambahkan ini jika timestamps manual
        'updated_at',   // Tambahkan ini jika timestamps manual
    ];
    
    // Karena Controller kita mengisi created_at/updated_at secara manual, 
    // mari kita pastikan fillable menampungnya:
    protected $dates = ['tanggal'];
    
    // =========================================================================
    // RELASI BELONGS TO
    // =========================================================================

    /**
     * Relasi ke peraturan asal (Peraturan yang melakukan aksi).
     * Kolom foreign key: peraturan_id
     */
    public function peraturanAsal()
    {
        // Model target adalah Peraturan. Foreign key adalah 'peraturan_id'
        return $this->belongsTo(Peraturan::class, 'peraturan_id');
    }

    /**
     * Relasi ke peraturan target (Peraturan yang dikenai aksi).
     * Kolom foreign key: target_id
     */
    public function peraturanTarget()
    {
        // Model target adalah Peraturan. Foreign key adalah 'target_id'
        return $this->belongsTo(Peraturan::class, 'target_id');
    }
}
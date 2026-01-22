<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pasal extends Model
{
    use HasFactory;

    // Menentukan nama tabel di database
    protected $table = 'pasal';
    
    // Menentukan primary key
    protected $primaryKey = 'id';
    
    // Karena tabel Anda mungkin tidak menggunakan timestamp created_at dan updated_at
    public $timestamps = false; 

    protected $fillable = [
        'dokumen_hukum_id', 
        'nomor', 
        'isi',
    ];

    /**
     * Relasi Many-to-One: Pasal ini dimiliki oleh satu Dokumen Hukum (Peraturan).
     */
    public function dokumenHukum()
    {
        // Foreign key di tabel 'pasal' adalah 'dokumen_hukum_id'
        // Local key di Model Peraturan (dokumen_hukum) adalah 'id'
        return $this->belongsTo(Peraturan::class, 'dokumen_hukum_id', 'id');
    }
}
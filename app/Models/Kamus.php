<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Kamus extends Model
{
    use HasFactory;

    // Menentukan nama tabel secara eksplisit
    protected $table = 'kamus';

    // Kolom yang boleh diisi (Mass Assignment)
    protected $fillable = [
        'istilah',
        'bidang',
        'dasar_hukum',
        'definisi',
    ];

    /**
     * Scope untuk pencarian (Opsional, untuk mempermudah Controller)
     */
    public function scopeSearch($query, $term)
    {
        return $query->where('istilah', 'like', "%{$term}%")
                     ->orWhere('bidang', 'like', "%{$term}%");
    }
}
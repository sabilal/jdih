<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Survey extends Model
{
    use HasFactory;

    protected $fillable = [
        'judul', 'slug', 'deskripsi', 'is_active', 'start_at', 'end_at'
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
    ];

    /**
     * Relasi ke Pertanyaan.
     * Mengatur urutan agar di Editor & Form Publik posisi tetap konsisten.
     */
    public function questions() 
    {
        return $this->hasMany(SurveyQuestion::class)->orderBy('urutan', 'asc');
    }
}
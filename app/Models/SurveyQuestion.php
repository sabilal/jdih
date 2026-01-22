<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SurveyQuestion extends Model {
    
    // Gunakan fillable agar lebih aman dan eksplisit
    protected $fillable = [
        'survey_id',
        'pertanyaan',
        'tipe',
        'options',
        'urutan'
    ];

    /**
     * Casting kolom 'options' menjadi array secara otomatis.
     * Saat kita menyimpan array dari Controller, Laravel otomatis mengubahnya ke JSON.
     * Saat kita memanggilnya di Blade, Laravel otomatis mengubahnya kembali jadi Array.
     */
    protected $casts = [
        'options' => 'array',
    ];

    /**
     * Relasi balik ke Survey.
     */
    public function survey()
    {
        return $this->belongsTo(Survey::class);
    }
}
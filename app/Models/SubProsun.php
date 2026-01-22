<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SubProsun extends Model
{
    use HasFactory;

    protected $table = 'subprosun';
    
    public $timestamps = true;

    protected $fillable = [
        'judul', 
        'prosuns_id', 
        'anggaran', 
        'status', 
        'tanggal', 
        'keterangan', 
        'document_path', 
        'is_public'
    ];

    protected $casts = [
        'is_public' => 'boolean',
        'anggaran'  => 'integer',
        'tanggal'   => 'date',
    ];

    /**
     * LOGIKA PENAMAAN FILE (DIPUSATKAN DI MODEL)
     * Fungsi ini akan membuat nama file yang rapi berdasarkan Judul Sub dan Judul Induk.
     */
    public static function generateCustomFileName($judulSub, $judulInduk, $extension): string
    {
        // Mengubah "Judul Dokumen" menjadi "judul-dokumen"
        $slugInduk = Str::slug($judulInduk);
        $slugSub   = Str::slug($judulSub);
        
        // Menggunakan timestamp agar nama file unik
        $timestamp = time();

        return "{$slugSub}_{$slugInduk}_{$timestamp}.{$extension}";
    }

    /**
     * Scope untuk pengurutan data otomatis.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->reorder()
            ->orderBy('tanggal', 'asc')
            ->orderBy('created_at', 'asc');
    }

    /**
     * Relasi ke model Prosun (Induk).
     */
    public function prosun(): BelongsTo
    {
        // Sesuaikan nama kolom foreign key 'prosuns_id'
        return $this->belongsTo(Prosun::class, 'prosuns_id');
    }
}
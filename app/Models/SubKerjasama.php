<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SubKerjasama extends Model
{
    use HasFactory;

    // Nama tabel sesuai database Anda
    protected $table = 'subkerjasama';
    
    public $timestamps = true;

    protected $fillable = [
        'judul', 
        'kerjasama_id', // SUDAH DIUBAH: Menggunakan kerjasama_id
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
     * LOGIKA PENAMAAN FILE
     */
    public static function generateCustomFileName($judulSub, $judulInduk, $extension): string
    {
        $slugInduk = Str::slug($judulInduk);
        $slugSub   = Str::slug($judulSub);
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
     * Relasi ke model Kerjasama (Induk).
     */
    public function kerjasama(): BelongsTo
    {
        // SUDAH DIUBAH: Menggunakan foreign key 'kerjasama_id'
        return $this->belongsTo(Kerjasama::class, 'kerjasama_id');
    }
}
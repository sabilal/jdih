<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SubAdvokasi extends Model
{
    use HasFactory;

    // Nama tabel sesuai di database
    protected $table = 'subadvokasi';
    
    // Pastikan timestamps aktif karena baru saja ditambahkan di SQL
    public $timestamps = true;

    protected $fillable = [
        'judul', 
        'advokasi_id', 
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
        'created_at' => 'datetime', // Menambahkan cast untuk timestamps
        'updated_at' => 'datetime',
    ];

    /**
     * LOGIKA PENAMAAN FILE
     * Mengamankan karakter agar tidak ada simbol aneh di nama file server
     */
    public static function generateCustomFileName($judulSub, $judulInduk, $extension): string
    {
        $slugInduk = Str::limit(Str::slug($judulInduk), 50, ''); // Batasi panjang slug induk
        $slugSub   = Str::limit(Str::slug($judulSub), 50, '');   // Batasi panjang slug sub
        
        $timestamp = time();

        return "{$slugSub}_{$slugInduk}_{$timestamp}.{$extension}";
    }

    /**
     * Scope untuk pengurutan data otomatis.
     * Digunakan oleh ->ordered() di controller.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        // Mengurutkan berdasarkan tanggal tertua ke terbaru, 
        // jika tanggal sama, urutkan berdasarkan waktu input (created_at)
        return $query->orderBy('tanggal', 'asc')
                     ->orderBy('created_at', 'asc');
    }

    /**
     * Relasi ke model Advokasi (Induk).
     */
    public function advokasi(): BelongsTo
    {
        return $this->belongsTo(Advokasi::class, 'advokasi_id');
    }
}
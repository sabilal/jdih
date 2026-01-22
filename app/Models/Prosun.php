<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prosun extends Model
{
    use HasFactory;

    // Nama tabel sesuai di database (pakai 's')
    protected $table = 'prosuns';

    /**
     * Mengaktifkan timestamps karena kita sudah menambahkan 
     * kolom created_at dan updated_at di database.
     */
    public $timestamps = true;

    protected $fillable = [
        'judul',
        'unit_kerja_id',
        'urgensi',
        'anggaran',
        'target',
        'keterangan'
    ];

    /**
     * Casting properti agar otomatis menjadi tipe data yang sesuai.
     */
    protected $casts = [
        'target'   => 'date',
        'anggaran' => 'decimal:2',
        // Opsional: Jika ingin memastikan timestamps selalu dalam format Carbon
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // ------------------------------
    // Relasi
    // ------------------------------

    /**
     * Relasi ke Unit Kerja
     */
    public function unitKerja(): BelongsTo
    {
        return $this->belongsTo(UnitKerja::class, 'unit_kerja_id');
    }

    /**
     * Relasi ke SubProsun / Tahapan
     * Menghubungkan ke tabel 'subprosun' (tanpa 's')
     */
    public function subprosuns(): HasMany
    {
        // prosuns_id adalah foreign key di tabel subprosun
        return $this->hasMany(SubProsun::class, 'prosuns_id', 'id')
                    ->orderBy('tanggal', 'asc'); // Diubah ke 'tanggal' sesuai kolom di subprosun
    }
}
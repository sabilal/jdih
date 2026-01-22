<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class Peraturan extends Model
{
    use HasFactory;

    protected $table = 'dokumen_hukum'; 
    protected $primaryKey = 'id';
    public $timestamps = true;

    protected $fillable = [
        'tipe_dokumen', 'judul', 'teu', 'nomor_peraturan', 'nomor_panggil', 'jenis_id', 'singkatan', 'cetakan',
        'penerbit', 'tanggal_penetapan', 'tanggal_pengundangan', 'deskripsi', 'sumber', 'subjek', 'isbn', 
        'status', 'bahasa', 'lokasi', 'bidang_hukum', 'nomor_induk_buku', 'lampiran_1', 'lampiran_2', 
        'keterangan', 'slug', 'view_count', 'download_count'
    ];

    protected $casts = [
        'tanggal_penetapan' => 'date', 'tanggal_pengundangan' => 'date',
        'created_at' => 'datetime', 'updated_at' => 'datetime',
        'view_count' => 'integer', 'download_count' => 'integer'
    ];

    protected static function booted()
    {
        static::addGlobalScope('peraturanOnly', fn(Builder $builder) => 
            $builder->where('tipe_dokumen', 'peraturan perundang-undangan')
        );
    }

    // --- RELASI DASAR ---
    public function jenis() { return $this->belongsTo(Jenis::class, 'jenis_id'); }
    public function pasals() { return $this->hasMany(Pasal::class, 'dokumen_hukum_id'); }
    public function relasi() { return $this->hasMany(PeraturanRelasi::class, 'peraturan_id'); }
    public function relasiTarget() { return $this->hasMany(PeraturanRelasi::class, 'target_id'); }
    
    public function scopePeraturanOnly($query) {
        return $query->whereHas('jenis', fn($q) => $q->where('peraturan', 1));
    }

    // --- RELASI MANY-TO-MANY (DIRINGKAS PENULISANNYA) ---
    private function baseRelasi($foreign, $related, $type) {
        return $this->belongsToMany(Peraturan::class, 'peraturan_relasi', $foreign, $related)
                    ->withPivot('keterangan', 'status', 'tanggal')
                    ->wherePivot('keterangan', $type);
    }

    public function targetMengubah() { return $this->baseRelasi('peraturan_id', 'target_id', 'mengubah'); }
    public function targetMencabut() { return $this->baseRelasi('peraturan_id', 'target_id', 'mencabut'); }
    public function terkaitMengubah() { return $this->baseRelasi('target_id', 'peraturan_id', 'mengubah'); }
    public function terkaitMencabut() { return $this->baseRelasi('target_id', 'peraturan_id', 'mencabut'); }
    
    public function mencabut() { return $this->targetMencabut(); }
    public function diubah() { return $this->targetMengubah(); }
    public function mencabut_oleh() { return $this->terkaitMencabut(); }
    public function mengubah_oleh() { return $this->terkaitMengubah(); }

    // --- FUNGSI PEMBANTU (DIRINGKAS LOGIKANYA) ---
    public function getRelasiTargetIds(string $aksi): array {
        $method = $aksi === 'mencabut' ? 'targetMencabut' : ($aksi === 'mengubah' ? 'targetMengubah' : null);
        return $method ? $this->$method()->pluck('target_id')->toArray() : [];
    }

    public function getRelasiTargetItems(string $aksi): array {
        $relasi = $aksi === 'mencabut' ? $this->targetMencabut() : ($aksi === 'mengubah' ? $this->targetMengubah() : null);
        if (!$relasi) return [];

        return $relasi->select('dokumen_hukum.id', 'judul', 'nomor_peraturan', 'slug')
            ->join('jenis', 'dokumen_hukum.jenis_id', '=', 'jenis.id')
            ->addSelect(DB::raw('jenis.nama as jenis_nama, YEAR(dokumen_hukum.tanggal_penetapan) as tahun'))
            ->get()->toArray();
    }
}
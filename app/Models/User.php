<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * Properti yang bisa diisi (Mass Assignment).
     * unit_kerja_id ditambahkan agar sistem bisa menyimpan asal UPT user.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'role',
        'unit_kerja_id', 
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Casting properti.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'unit_kerja_id' => 'integer',
        ];
    }

    /**
     * RELASI: User belongs to UnitKerja.
     * Menggunakan path lengkap \App\Models\UnitKerja untuk mencegah Error 500 'Class not found'
     */
    public function unitKerja(): BelongsTo
    {
        return $this->belongsTo(\App\Models\UnitKerja::class, 'unit_kerja_id');
    }

    /**
     * Scope untuk mempermudah memanggil user yang aktif saja.
     * Contoh: User::active()->get();
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Helper khusus untuk mengecek Role pengguna.
     */
    public function hasRole(...$roles): bool
    {
        // Jika user tidak aktif, jangan beri akses apapun
        if (!$this->is_active) {
            return false;
        }

        // Jika user adalah Superadmin, selalu beri akses penuh
        if ($this->role === 'superadmin') {
            return true;
        }

        return in_array($this->role, $roles);
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Settings extends Model
{
    // Merujuk ke tabel yang sama yaitu 'settings'
    protected $table = 'settings';

    // Kolom yang dapat diisi secara massal
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * Helper Fungsi: Ambil nilai berdasarkan key
     * Otomatis melakukan json_decode jika data yang diambil adalah format JSON
     */
    public static function getValue($key, $default = null)
    {
        $setting = self::where('key', $key)->first();
        
        if (!$setting) {
            return $default;
        }

        $value = $setting->value;

        // Cek apakah string merupakan JSON agar bisa diakses sebagai Object
        $decoded = json_decode($value);
        if (json_last_error() === JSON_ERROR_NONE && !is_numeric($value)) {
            return $decoded;
        }

        return $value;
    }

    /**
     * Helper Fungsi: Simpan atau Update nilai
     * Otomatis melakukan json_encode jika input yang diberikan berupa array
     */
    public static function setValue($key, $value)
    {
        // Jika input berupa array, ubah ke JSON sebelum disimpan ke database
        if (is_array($value)) {
            $value = json_encode($value);
        }

        return self::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }
}
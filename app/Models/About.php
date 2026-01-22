<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class About extends Model
{
    // Merujuk ke tabel yang sama dengan Settings
    protected $table = 'settings';

    protected $fillable = ['key', 'value'];

    /**
     * Helper yang sama dengan Settings agar konsisten
     */
    public static function getValue($key, $default = null)
    {
        $setting = self::where('key', $key)->first();
        if (!$setting) return $default;

        $value = $setting->value;
        $decoded = json_decode($value);
        if (json_last_error() === JSON_ERROR_NONE && !is_numeric($value)) {
            return $decoded;
        }
        return $value;
    }

    public static function setValue($key, $value)
    {
        if (is_array($value)) {
            $value = json_encode($value);
        }
        return self::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
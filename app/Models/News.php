<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class News extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'content',
        'thumbnail',
        'category_id',
        'published_at'
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    // ------------------------------
    // Generate slug unik tanpa uniqid
    // ------------------------------
    public static function generateUniqueSlug($title, $id = null)
    {
        $slug = Str::slug($title);
        $originalSlug = $slug;

        $counter = 2;

        // Cek slug existing
        while (
            self::where('slug', $slug)
                ->when($id, fn($q) => $q->where('id', '!=', $id))
                ->exists()
        ) {
            $slug = $originalSlug . '-' . $counter;
            $counter++;
        }

        return $slug;
    }

    protected static function boot()
    {
        parent::boot();

        // On create
        static::creating(function ($news) {
            $news->slug = self::generateUniqueSlug($news->title);
        });

        // On update → update slug kalau title berubah
        static::updating(function ($news) {
            if ($news->isDirty('title')) {
                $news->slug = self::generateUniqueSlug($news->title, $news->id);
            }
        });
    }
}

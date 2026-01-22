<?php

namespace App\Http\Controllers;

use App\Models\News;
use Illuminate\Http\Request;

class NewsPublicController extends Controller
{
    /**
     * Halaman daftar berita + pencarian
     */
    public function index(Request $request)
    {
        $query = News::query()
                     ->where('is_approved', true); // hanya yang sudah diapprove

        // Jika ada kata kunci pencarian
        if ($request->filled('q')) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', '%' . $request->q . '%')
                  ->orWhere('content', 'like', '%' . $request->q . '%');
            });
        }

        // Pagination
        $news = $query->latest()->paginate(6)->withQueryString();

        return view('news.index', compact('news'));
    }

    /**
     * Halaman detail berita
     */
    public function show($slug)
    {
        $news = News::where('slug', $slug)
                    ->where('is_approved', true) // hanya yang sudah diapprove
                    ->firstOrFail();

        // Berita terkait (3 berita terbaru lainnya yang sudah diapprove)
        $relatedNews = News::where('id', '!=', $news->id)
                            ->where('is_approved', true)
                            ->latest()
                            ->take(3)
                            ->get();

        return view('news.show', compact('news', 'relatedNews'));
    }
}

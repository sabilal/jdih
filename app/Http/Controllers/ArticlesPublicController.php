<?php

namespace App\Http\Controllers;

use App\Models\Articles;
use Illuminate\Http\Request;

class ArticlesPublicController extends Controller
{
    /**
     * Halaman daftar berita + pencarian
     */
    public function index(Request $request)
    {
        $query = Articles::query();

        // Jika ada kata kunci pencarian
        if ($request->filled('q')) {
            $query->where(function ($q) use ($request) {
                $q->where('title', 'like', '%' . $request->q . '%')
                  ->orWhere('content', 'like', '%' . $request->q . '%');
            });
        }

        // Pagination
        $articles = $query->latest()->paginate(6)->withQueryString();

        return view('articles.index', compact('articles'));
    }

    /**
     * Halaman detail berita
     */
    public function show($slug)
    {
        $articles = Articles::where('slug', $slug)->firstOrFail();

        // Berita terkait (3 berita terbaru lainnya)
        $relatedArticles = Articles::where('id', '!=', $articles->id)
                            ->latest()
                            ->take(3)
                            ->get();

        return view('articles.show', compact('articles', 'relatedArticles'));
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\News;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class NewsController extends Controller
{
    /** List Data */
    public function index()
    {
        return view('admin.news.index', [
            'news' => News::latest()->paginate(10)
        ]);
    }

    /** Form Create */
    public function create()
    {
        return view('admin.news.create', [
            'categories' => Category::all(),
            'news' => null
        ]);
    }

    /** Store Data */
    public function store(Request $request)
    {
        $request->validate([
            'title'       => 'required|max:255',
            'content'     => 'nullable',
            'thumbnail'   => 'nullable|image|max:2048',
            'category_id' => 'nullable|exists:categories,id',
            'published_at'=> 'nullable|date',
        ]);

        // --- PROTEKSI XSS (Input Sanitization) ---
        // List tag yang diperbolehkan untuk konten Summernote
        $allowed_tags = '<p><a><b><i><u><ul><li><ol><table><tr><td><th><thead><tbody><br><strong><em><h1><h2><h3><h4><h5><h6>';
        $clean_content = strip_tags($request->content, $allowed_tags);

        // Upload thumbnail jika ada
        $thumbnail = $request->hasFile('thumbnail')
            ? $request->file('thumbnail')->store('news', 'public')
            : null;

        News::create([
            'title'        => $request->title,
            'slug'         => Str::slug($request->title),
            'content'      => $clean_content, // Menggunakan konten yang sudah bersih
            'thumbnail'    => $thumbnail,
            'category_id'  => $request->category_id,
            'published_at' => $request->published_at
        ]);

        return redirect()->route('admin.news.index')
            ->with('success', 'Berita berhasil dibuat.');
    }

    /** Edit Form */
    public function edit(News $news)
    {
        return view('admin.news.edit', [
            'news'       => $news,
            'categories' => Category::all()
        ]);
    }

    /** Update Data */
    public function update(Request $request, News $news)
    {
        $request->validate([
            'title'       => 'required|max:255',
            'content'     => 'nullable',
            'thumbnail'   => 'nullable|image|max:2048',
            'category_id' => 'nullable|exists:categories,id',
            'published_at'=> 'nullable|date',
        ]);

        // --- PROTEKSI XSS (Input Sanitization) ---
        $allowed_tags = '<p><a><b><i><u><ul><li><ol><table><tr><td><th><thead><tbody><br><strong><em><h1><h2><h3><h4><h5><h6>';
        $clean_content = strip_tags($request->content, $allowed_tags);

        $thumbnail = $news->thumbnail;

        // Replace thumbnail jika upload baru
        if ($request->hasFile('thumbnail')) {
            if ($thumbnail) Storage::disk('public')->delete($thumbnail);
            $thumbnail = $request->file('thumbnail')->store('news', 'public');
        }

        $news->update([
            'title'        => $request->title,
            'slug'         => Str::slug($request->title),
            'content'      => $clean_content, // Menggunakan konten yang sudah bersih
            'thumbnail'    => $thumbnail,
            'category_id'  => $request->category_id,
            'published_at' => $request->published_at
        ]);

        return redirect()->route('admin.news.index')
            ->with('success', 'Berita berhasil diperbarui.');
    }

    /** Delete Data */
    public function destroy(News $news)
    {
        if ($news->thumbnail) {
            Storage::disk('public')->delete($news->thumbnail);
        }

        $news->delete();

        return redirect()->route('admin.news.index')
            ->with('success', 'Berita berhasil dihapus.');
    }

    /** Upload Gambar Summernote */
    public function uploadImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:3072',
        ]);

        $file = $request->file('image');
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = $file->getClientOriginalExtension();
        $filename = Str::slug($originalName) . '.' . $extension;
        $i = 1;

        // cek file sudah ada, tambahkan (1),(2),dst
        while (Storage::disk('public')->exists('news/content/' . $filename)) {
            $filename = Str::slug($originalName) . "($i)." . $extension;
            $i++;
        }

        $path = $file->storeAs('news/content', $filename, 'public');

        return response()->json([
            'url' => asset('storage/' . $path)
        ]);
    }
    
    public function toggleApprove($id)
    {
        $news = News::findOrFail($id);
        $news->is_approved = !$news->is_approved;
        $news->save();
        return redirect()->back()->with('success', 'Status approval berita telah diperbarui.');
    }

}
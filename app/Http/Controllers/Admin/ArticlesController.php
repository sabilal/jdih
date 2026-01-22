<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Articles;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ArticlesController extends Controller
{
    /**
     * Helper untuk mencatat log aktivitas ke database
     */
    private function logActivity($activity, $request)
    {
        DB::table('activity_logs')->insert([
            'user_name'  => auth()->user()->name ?? 'System',
            'activity'   => $activity,
            'ip_address' => $request->ip(),
            'created_at' => Carbon::now('Asia/Jakarta'),
            'updated_at' => Carbon::now('Asia/Jakarta'),
        ]);
    }

    /** List Data */
    public function index()
    {
        return view('admin.articles.index', [
            'articles' => Articles::latest()->paginate(10)
        ]);
    }

    /** Form Create */
    public function create()
    {
        return view('admin.articles.create', [
            'categories' => Category::all(),
            'article'    => null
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
        // Menjaga format Summernote tetap aman tanpa mengizinkan script berbahaya
        $allowed_tags = '<p><a><b><i><u><ul><li><ol><table><tr><td><th><thead><tbody><br><strong><em><h1><h2><h3><h4><h5><h6>';
        $clean_content = strip_tags($request->content, $allowed_tags);

        // Upload thumbnail jika ada
        $thumbnail = $request->hasFile('thumbnail')
            ? $request->file('thumbnail')->store('articles', 'public')
            : null;

        $article = Articles::create([
            'title'        => $request->title,
            'slug'         => Str::slug($request->title),
            'content'      => $clean_content, // Simpan konten yang sudah bersih
            'thumbnail'    => $thumbnail,
            'category_id'  => $request->category_id,
            'published_at' => $request->published_at
        ]);

        // CATAT LOG
        $this->logActivity("Membuat Artikel Baru: " . Str::limit($request->title, 50), $request);

        return redirect()->route('admin.articles.index')
            ->with('success', 'Artikel berhasil dibuat.');
    }

    /** Edit Form */
    public function edit(Articles $article)
    {
        return view('admin.articles.edit', [
            'article'     => $article,
            'categories'  => Category::all()
        ]);
    }

    /** Update Data */
    public function update(Request $request, Articles $article)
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

        $thumbnail = $article->thumbnail;

        // Replace thumbnail jika upload baru
        if ($request->hasFile('thumbnail')) {
            if ($thumbnail) Storage::disk('public')->delete($thumbnail);
            $thumbnail = $request->file('thumbnail')->store('articles', 'public');
        }

        $article->update([
            'title'        => $request->title,
            'slug'         => Str::slug($request->title),
            'content'      => $clean_content, // Simpan konten yang sudah bersih
            'thumbnail'    => $thumbnail,
            'category_id'  => $request->category_id,
            'published_at' => $request->published_at
        ]);

        // CATAT LOG
        $this->logActivity("Memperbarui Artikel: " . Str::limit($request->title, 50), $request);

        return redirect()->route('admin.articles.index')
            ->with('success', 'Artikel berhasil diperbarui.');
    }

    /** Delete Data */
    public function destroy(Request $request, Articles $article)
    {
        $title = $article->title;

        if ($article->thumbnail) {
            Storage::disk('public')->delete($article->thumbnail);
        }

        $article->delete();

        // CATAT LOG
        $this->logActivity("Menghapus Artikel: " . Str::limit($title, 50), $request);

        return redirect()->route('admin.articles.index')
            ->with('success', 'Artikel berhasil dihapus.');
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

        // Jika file ada, rename (1), (2), dst
        while (Storage::disk('public')->exists('articles/content/' . $filename)) {
            $filename = Str::slug($originalName) . "($i)." . $extension;
            $i++;
        }

        $path = $file->storeAs('articles/content', $filename, 'public');

        // CATAT LOG (Opsional untuk upload gambar dalam konten)
        $this->logActivity("Upload Gambar Artikel: " . $filename, $request);

        return response()->json([
            'url' => asset('storage/' . $path)
        ]);
    }

    /** Toggle Approval Status */
    public function toggleApprove(Request $request, $id)
    {
        $article = Articles::findOrFail($id);
        $article->is_approved = !$article->is_approved;
        $article->save();

        $status = $article->is_approved ? 'Approved' : 'Unapproved';
        
        // CATAT LOG
        $this->logActivity("Mengubah Status Approval Artikel: " . Str::limit($article->title, 40) . " menjadi $status", $request);

        return redirect()->back()->with('success', 'Status approval berita telah diperbarui.');
    }
}
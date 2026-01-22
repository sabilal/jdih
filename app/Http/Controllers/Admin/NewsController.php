<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\News;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class NewsController extends Controller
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
        $search = request('search');
        
        $news = News::when($search, function($query, $search) {
            return $query->where('title', 'like', '%' . $search . '%');
        })->latest()->paginate(10)->withQueryString();

        return view('admin.news.index', compact('news'));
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

        // Upload thumbnail ke disk 'public' (storage/app/public/news)
        $thumbnail = $request->hasFile('thumbnail')
            ? $request->file('thumbnail')->store('news', 'public')
            : null;

        $news = News::create([
            'title'        => $request->title,
            'slug'         => Str::slug($request->title),
            'content'      => $request->content,
            'thumbnail'    => $thumbnail, 
            'category_id'  => $request->category_id,
            'published_at' => $request->published_at,
            'is_approved'  => false 
        ]);

        $this->logActivity("Membuat Berita Baru: " . Str::limit($request->title, 50), $request);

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

        $thumbnail = $news->thumbnail;

        if ($request->hasFile('thumbnail')) {
            // Hapus foto lama dari disk public jika ada
            if ($thumbnail) {
                Storage::disk('public')->delete($thumbnail);
            }
            $thumbnail = $request->file('thumbnail')->store('news', 'public'); 
        }

        $news->update([
            'title'        => $request->title,
            'slug'         => Str::slug($request->title),
            'content'      => $request->content,
            'thumbnail'    => $thumbnail,
            'category_id'  => $request->category_id,
            'published_at' => $request->published_at
        ]);

        $this->logActivity("Memperbarui Berita: " . Str::limit($request->title, 50), $request);

        return redirect()->route('admin.news.index')
            ->with('success', 'Berita berhasil diperbarui.');
    }

    /** Delete Data */
    public function destroy(Request $request, News $news)
    {
        $title = $news->title;

        if ($news->thumbnail) {
            Storage::disk('public')->delete($news->thumbnail);
        }

        $news->delete();

        $this->logActivity("Menghapus Berita: " . Str::limit($title, 50), $request);

        return redirect()->route('admin.news.index')
            ->with('success', 'Berita berhasil dihapus.');
    }

    /** * Upload Gambar Summernote (SOLUSI WSL & SERVER) 
     * Menggunakan url() agar otomatis menyesuaikan environment (Local/Prod)
     */
    public function uploadImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:3072',
        ]);

        $file = $request->file('image');
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = $file->getClientOriginalExtension();
        
        // Bersihkan nama file dari karakter aneh
        $filename = Str::slug($originalName) . '.' . $extension;
        $i = 1;

        // Cek duplikasi file
        while (Storage::disk('public')->exists('news/content/' . $filename)) {
            $filename = Str::slug($originalName) . "($i)." . $extension;
            $i++;
        }

        $path = $file->storeAs('news/content', $filename, 'public');
        
        // Mencatat log upload
        $this->logActivity("Upload Gambar Summernote: " . $filename, $request);

        // Mengembalikan URL full menggunakan helper url()
        return response()->json([
            'url' => url('storage/' . $path)
        ]);
    }
    
    /** Toggle Approval Status */
    public function toggleApprove(Request $request, $id)
    {
        $news = News::findOrFail($id);
        $news->is_approved = !$news->is_approved;
        $news->save();

        $statusLabel = $news->is_approved ? 'Disetujui (Approved)' : 'Batal Setuju (Unapproved)';
        
        $this->logActivity("Mengubah Status Approval Berita: " . Str::limit($news->title, 40) . " menjadi $statusLabel", $request);

        return redirect()->back()->with('success', 'Status approval berita telah diperbarui.');
    }
}
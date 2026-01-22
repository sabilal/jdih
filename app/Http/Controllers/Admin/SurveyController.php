<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Survey;
use App\Models\SurveyQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB; // Tambahkan ini untuk akses database langsung di result

class SurveyController extends Controller
{
    // ===============================================
    // 1. MANAJEMEN SURVEY (INDUK)
    // ===============================================

    public function index(Request $request)
    {
        $query = Survey::query();
        
        if ($request->filled('search')) {
            $query->where('judul', 'like', '%' . $request->search . '%');
        }
        
        $surveys = $query->latest()->paginate(10);
        return view('admin.survey.index', compact('surveys'));
    }

    public function create()
    {
        return view('admin.survey.form');
    }

    public function store(Request $request)
    {
        $request->validate([
            'judul'     => 'required|string|max:255',
            'is_active' => 'required|boolean',
            'start_at'  => 'nullable|date',
            'end_at'    => 'nullable|date|after_or_equal:start_at',
        ]);

        Survey::create([
            'judul'     => $request->judul,
            'slug'      => Str::slug($request->judul) . '-' . rand(100, 999),
            'deskripsi' => $request->deskripsi,
            'is_active' => $request->is_active,
            'start_at'  => $request->start_at,
            'end_at'    => $request->end_at,
        ]);

        return redirect()->route('admin.survey.index')->with('success', 'Survey berhasil dibuat.');
    }

    public function show($id) 
    {
        try {
            $survey = Survey::with(['questions' => function($q) {
                $q->orderBy('urutan', 'asc');
            }])->findOrFail($id);
            
            return view('admin.survey.show', compact('survey'));
        } catch (\Exception $e) {
            return redirect()->route('admin.survey.index')->with('error', 'Survey tidak ditemukan.');
        }
    }

    public function edit($id)
    {
        $survey = Survey::findOrFail($id);
        return view('admin.survey.form', compact('survey'));
    }

    public function update(Request $request, $id)
    {
        $survey = Survey::findOrFail($id);

        $request->validate([
            'judul'     => 'required|string|max:255',
            'is_active' => 'required|boolean',
            'start_at'  => 'nullable|date',
            'end_at'    => 'nullable|date|after_or_equal:start_at',
        ]);

        $survey->update([
            'judul'     => $request->judul,
            'slug'      => Str::slug($request->judul),
            'deskripsi' => $request->deskripsi,
            'is_active' => $request->is_active,
            'start_at'  => $request->start_at,
            'end_at'    => $request->end_at,
        ]);

        return redirect()->route('admin.survey.index')->with('success', 'Survey diperbarui.');
    }

    public function destroy($id)
    {
        $survey = Survey::findOrFail($id);
        $survey->questions()->delete();
        $survey->delete();
        
        return redirect()->route('admin.survey.index')->with('success', 'Survey dihapus.');
    }

    // ===============================================
    // 2. MANAJEMEN PERTANYAAN
    // ===============================================

    public function storeQuestion(Request $request, $surveyId)
    {
        $survey = Survey::findOrFail($surveyId);

        $request->validate([
            'pertanyaan' => 'required|string|max:255',
            'tipe'       => 'required|in:text,textarea,rating,radio,checkbox',
            'options'    => 'nullable|string',
        ]);

        $lastOrder = $survey->questions()->max('urutan') ?? 0;

        $options = null;
        if (in_array($request->tipe, ['radio', 'checkbox']) && $request->options) {
            $options = array_map('trim', explode(',', $request->options));
        }

        $survey->questions()->create([
            'pertanyaan' => $request->pertanyaan,
            'tipe'       => $request->tipe,
            'options'    => $options,
            'urutan'     => $lastOrder + 1,
        ]);

        return back()->with('success', 'Pertanyaan berhasil ditambahkan.');
    }

    public function updateQuestion(Request $request, $surveyId, $questionId)
    {
        $question = SurveyQuestion::where('survey_id', $surveyId)->findOrFail($questionId);

        $request->validate([
            'pertanyaan' => 'required|string|max:255',
            'tipe'       => 'required|in:text,textarea,rating,radio,checkbox',
            'options'    => 'nullable|string',
        ]);

        $options = null;
        if (in_array($request->tipe, ['radio', 'checkbox']) && $request->options) {
            $options = array_map('trim', explode(',', $request->options));
        }

        $question->update([
            'pertanyaan' => $request->pertanyaan,
            'tipe'       => $request->tipe,
            'options'    => $options,
        ]);

        return back()->with('success', 'Pertanyaan berhasil diperbarui.');
    }

    public function destroyQuestion($surveyId, $questionId)
    {
        $question = SurveyQuestion::where('survey_id', $surveyId)->findOrFail($questionId);
        $question->delete();
        
        return back()->with('success', 'Pertanyaan berhasil dihapus.');
    }

    public function reorderQuestions(Request $request)
    {
        $request->validate([
            'order' => 'required|array',
            'order.*.id' => 'required|exists:survey_questions,id',
            'order.*.position' => 'required|integer',
        ]);

        foreach ($request->order as $item) {
            SurveyQuestion::where('id', $item['id'])->update([
                'urutan' => $item['position']
            ]);
        }

        return response()->json(['status' => 'success', 'message' => 'Urutan berhasil diperbarui']);
    }

    // ===============================================
    // 3. HASIL SURVEY (RESULTS) - PERBAIKAN FINAL
    // ===============================================

    public function results($id)
    {
        try {
            // Ambil data survey beserta pertanyaannya
            $survey = Survey::with(['questions' => function($q) {
                $q->orderBy('urutan', 'asc');
            }])->findOrFail($id);

            // Kita kirimkan survey ke view. Jawaban akan dihitung di Blade 
            // menggunakan bantuan helper DB agar lebih stabil
            return view('admin.survey.results', compact('survey'));
        } catch (\Exception $e) {
            return redirect()->route('admin.survey.index')->with('error', 'Gagal memuat hasil survey.');
        }
    }
}
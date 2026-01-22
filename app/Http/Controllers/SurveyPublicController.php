<?php

namespace App\Http\Controllers;

use App\Models\Survey;
use App\Models\SurveyRespondent;
use App\Models\SurveyAnswer;
use Illuminate\Http\Request;
use Carbon\Carbon;

class SurveyPublicController extends Controller
{
    public function show($slug)
    {
        $now = Carbon::now();
        
        \Carbon\Carbon::setLocale('id'); 
        setlocale(LC_TIME, 'id_ID.utf8', 'id_ID', 'id');

        $survey = Survey::with(['questions' => function($q) {
                        $q->orderBy('urutan', 'asc');
                    }])
                    ->where('slug', $slug)
                    ->where('is_active', 1)
                    ->firstOrFail();

        // VALIDASI WAKTU
        if ($survey->start_at && $now->lt($survey->start_at)) {
            return view('survey', [
                'survey' => $survey,
                'status' => 'belum_mulai',
                'message' => 'Mohon maaf, link ini baru akan dibuka pada ' . $survey->start_at->translatedFormat('j F Y, G:i') . ' WIB.'
            ]);
        }

        if ($survey->end_at && $now->gt($survey->end_at)) {
            return view('survey', [
                'survey' => $survey,
                'status' => 'berakhir',
                'message' => 'Mohon maaf, batas waktu pengisian telah berakhir pada ' . $survey->end_at->translatedFormat('j F Y, G:i') . ' WIB.'
            ]);
        }
        
        return view('survey', compact('survey'));
    }

    public function submit(Request $request, $slug)
    {
        $now = Carbon::now();
        $survey = Survey::where('slug', $slug)->firstOrFail();

        // Cek jika survey sudah ditutup saat user menekan submit
        if ($survey->end_at && $now->gt($survey->end_at)) {
            return redirect()->route('survey', $slug)->with('error', 'Waktu pengisian telah habis.');
        }

        // Simpan Respondent murni (Hanya Link ke Survey ID dan Metadata Sistem)
        $respondent = SurveyRespondent::create([
            'survey_id'  => $survey->id,
            'nama'       => 'Anonim', // Default karena input dihapus
            'ip_address' => $request->ip(),
        ]);

        // Simpan Jawaban yang datang dari Loop Pertanyaan di Form
        if ($request->has('answers')) {
            foreach ($request->answers as $questionId => $value) {
                // Menangani jawaban array (seperti checkbox) menjadi string koma
                $finalValue = is_array($value) ? implode(', ', $value) : $value;

                if ($finalValue !== null && $finalValue !== '') {
                    SurveyAnswer::create([
                        'survey_respondent_id' => $respondent->id,
                        'survey_question_id'   => $questionId,
                        'jawaban'              => $finalValue, 
                    ]);
                }
            }
        }

        return back()->with('completed', true);
    }
}
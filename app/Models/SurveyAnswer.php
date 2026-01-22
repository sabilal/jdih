<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SurveyAnswer extends Model
{
    protected $fillable = [
        'survey_respondent_id',
        'survey_question_id',
        'jawaban'
    ];

    /**
     * Relasi ke Pertanyaan
     */
    public function question()
    {
        // Pastikan nama foreign key di tabel survey_answers adalah survey_question_id
        return $this->belongsTo(SurveyQuestion::class, 'survey_question_id');
    }

    /**
     * Relasi ke Responden
     */
    public function respondent()
    {
        return $this->belongsTo(SurveyRespondent::class, 'survey_respondent_id');
    }
}
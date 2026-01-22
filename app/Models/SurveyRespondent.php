<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SurveyRespondent extends Model
{
    protected $guarded = [];

    public function answers()
    {
        return $this->hasMany(SurveyAnswer::class, 'survey_respondent_id');
    }
}
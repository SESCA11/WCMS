<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerSatisfactionSurvey extends Model
{
    protected $fillable = ['complaint_id', 'recorded_by', 'rating', 'comment'];

    public function complaint()
    {
        return $this->belongsTo(Complaint::class);
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}

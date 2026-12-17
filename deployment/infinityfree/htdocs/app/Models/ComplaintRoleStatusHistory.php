<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ComplaintRoleStatusHistory extends Model
{
    protected $guarded = [];

    public function complaint()
    {
        return $this->belongsTo(Complaint::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}

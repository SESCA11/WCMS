<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ThreeplComplaint extends Model
{
    protected $table = 'threepl_complaint_details';

    protected $guarded = [];

    public function complaint() { return $this->belongsTo(Complaint::class); }
    public function vendor() { return $this->belongsTo(Vendor::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}

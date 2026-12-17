<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StatusHistory extends Model { protected $fillable=['complaint_id','user_id','from_status','to_status','note']; public function user(){return $this->belongsTo(User::class);} }

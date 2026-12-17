<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model;
class Revision extends Model { protected $table='complaint_revisions'; protected $fillable=['complaint_id','user_id','type','reason','fields','status']; public function user(){return $this->belongsTo(User::class);} }

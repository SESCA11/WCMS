<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model;
class Assignment extends Model {protected $table='complaint_assignments';protected $guarded=[];protected $casts=['assigned_at'=>'datetime','deadline'=>'datetime'];public function vendor(){return $this->belongsTo(Vendor::class);} public function assigner(){return $this->belongsTo(User::class,'assigned_by');} }

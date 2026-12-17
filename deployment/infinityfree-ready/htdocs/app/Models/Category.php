<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model;
class Category extends Model {protected $table='complaint_categories';protected $fillable=['name','default_sla_hours','evidence_required','active'];protected $casts=['evidence_required'=>'boolean','active'=>'boolean'];}

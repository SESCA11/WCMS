<?php
namespace App\Models; use Illuminate\Database\Eloquent\Model;
class Closure extends Model {protected $table='complaint_closures';protected $guarded=[];protected $casts=['closed_at'=>'datetime'];}

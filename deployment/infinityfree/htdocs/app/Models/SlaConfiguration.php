<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SlaConfiguration extends Model
{
    public const HOURS_BY_PRIORITY = [
        'Low' => 120,
        'Medium' => 96,
        'High' => 72,
        'Critical' => 24,
    ];

    protected $guarded = [];
    protected $casts = ['active' => 'boolean'];
}

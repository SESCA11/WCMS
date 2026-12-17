<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class City extends Model
{
    protected $table = 'complaint_cities';

    protected $fillable = ['name', 'active'];

    protected $casts = ['active' => 'boolean'];

    public static function canonicalName(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return static::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($value)])
            ->where('active', true)
            ->value('name');
    }

    public static function resolveName(?string $value): ?string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string) $value));
        if ($value === '') {
            return null;
        }

        return static::canonicalName($value) ?? $value;
    }
}

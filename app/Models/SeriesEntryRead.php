<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SeriesEntryRead extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'series_id',
        'series_entry_id',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'series_id' => 'integer',
            'series_entry_id' => 'integer',
            'read_at' => 'datetime',
        ];
    }
}

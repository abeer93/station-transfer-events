<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransferEvent extends Model
{
    protected $fillable = [
        'event_id',
        'station_id',
        'amount',
        'status',
        'event_created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'event_created_at' => 'datetime',
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UnavailableSlot extends Model
{
    use HasFactory;

    protected $fillable = [
        'date',
        'time_slot',
        'reason',
    ];
}

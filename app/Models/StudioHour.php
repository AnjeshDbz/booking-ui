<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Weekly opening hours, studio-local time. weekday: 0 = Sunday … 6 = Saturday. */
class StudioHour extends Model
{
    public $timestamps = false;

    protected $fillable = ['studio_id', 'weekday', 'opens_at', 'closes_at'];

    public const DAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];
}

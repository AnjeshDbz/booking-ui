<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WeeklySchedule extends Model
{
    protected $fillable = ['day_of_week', 'time_slot', 'is_active'];
}

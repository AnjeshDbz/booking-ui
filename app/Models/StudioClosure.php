<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A period when a studio can't be booked (UTC). */
class StudioClosure extends Model
{
    protected $fillable = ['studio_id', 'starts_at', 'ends_at', 'reason'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}

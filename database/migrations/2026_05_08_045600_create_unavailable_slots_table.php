<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('unavailable_slots', function (Blueprint $row) {
            $row->id();
            $row->date('date');
            $row->string('time_slot'); // e.g. "09:00 AM"
            $row->string('reason')->nullable();
            $row->timestamps();
            
            $row->unique(['date', 'time_slot']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('unavailable_slots');
    }
};

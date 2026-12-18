<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('business_name')->default('Bookly');
            $table->string('business_email')->nullable();
            $table->string('business_phone')->nullable();
            $table->string('currency_symbol')->default('$');
            $table->string('opening_time')->default('09:00 AM');
            $table->string('closing_time')->default('06:00 PM');
            $table->timestamps();
        });

        // Insert default record
        DB::table('settings')->insert([
            'business_name' => 'Bookly',
            'business_email' => 'contact@bookly.com',
            'business_phone' => '+1 (555) 000-0000',
            'currency_symbol' => '$',
            'opening_time' => '09:00 AM',
            'closing_time' => '06:00 PM',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};

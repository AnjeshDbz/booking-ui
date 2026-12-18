<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Payment gateway settings managed from Admin → Settings.
     * Empty keys fall back to RAZORPAY_KEY / RAZORPAY_SECRET in .env.
     */
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->boolean('payment_enabled')->default(true);
            $table->string('razorpay_key_id')->nullable();
            $table->text('razorpay_key_secret')->nullable(); // encrypted with APP_KEY
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['payment_enabled', 'razorpay_key_id', 'razorpay_key_secret']);
        });
    }
};

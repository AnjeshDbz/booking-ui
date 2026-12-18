<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * settings.razorpay_webhook_secret: lets Razorpay confirm payments server-to-server,
     *   so a booking is marked paid even if the guest closes the tab before returning.
     * users.two_factor_*: optional authenticator-app sign-in codes for team accounts
     *   (secret + recovery codes are stored encrypted).
     */
    public function up(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->text('razorpay_webhook_secret')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('razorpay_webhook_secret'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']));
    }
};

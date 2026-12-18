<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * users.role: role-based access (admin = everything, staff = bookings only).
     *   Existing accounts become 'admin', so nobody loses access.
     *
     * appointments.hold_expires_at: a slot held during online checkout is released
     *   after this time if payment never arrives, so abandoned or fake checkouts
     *   can't block the calendar indefinitely. NULL = a normal booking (never expires).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('staff'); // least privilege for any new account
        });
        DB::table('users')->update(['role' => 'admin']);  // existing account(s) keep full access

        Schema::table('appointments', function (Blueprint $table) {
            $table->timestamp('hold_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('role'));
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn('hold_expires_at'));
    }
};

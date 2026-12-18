<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The admin panel can mark a booking "completed", but the original enum
     * only allowed pending/confirmed/cancelled, so MySQL rejected the update.
     *
     * 'completed' is appended at the END of the list so MySQL/MariaDB can apply
     * it as an instant, metadata-only change (no table copy).
     */
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            $sql = "ALTER TABLE appointments MODIFY status ENUM('pending','confirmed','cancelled','completed') NOT NULL DEFAULT 'pending'";
            try {
                DB::statement($sql . ', ALGORITHM=INSTANT');
            } catch (\Throwable $e) {
                DB::statement($sql);
            }
        } else {
            Schema::table('appointments', function (Blueprint $table) {
                $table->enum('status', ['pending', 'confirmed', 'cancelled', 'completed'])->default('pending')->change();
            });
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            DB::table('appointments')->where('status', 'completed')->update(['status' => 'confirmed']);
            DB::statement("ALTER TABLE appointments MODIFY status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending'");
        }
    }
};

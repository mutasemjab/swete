<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Distinguishes a fault code (e.g. D4.1) from a control parameter (e.g. Pr01) — two
    // genuinely different things an admin states explicitly; every pre-existing row is a
    // fault code, since no parameters were tracked here before this column existed.
    public function up(): void
    {
        Schema::table('alarm_codes', function (Blueprint $table) {
            $table->string('kind', 20)->default('alarm')->after('control_system_id');
        });
    }

    public function down(): void
    {
        Schema::table('alarm_codes', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};

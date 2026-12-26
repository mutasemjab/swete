<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            // Set by the maintenance manager once they commit to an actual visit date for an
            // approved request — see MaintenanceRequestController::schedule(). Distinct from the
            // customer's own preferred_date.
            $table->date('scheduled_date')->nullable()->after('preferred_date');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('maintenance_requests', function (Blueprint $table) {
            $table->dropColumn('scheduled_date');
        });
    }
};

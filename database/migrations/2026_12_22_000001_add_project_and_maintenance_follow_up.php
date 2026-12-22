<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->date('execution_start_date')->nullable();
            $table->date('execution_end_date')->nullable();
        });
        Schema::table('equipment_units', fn (Blueprint $table) => $table->string('coverage_type', 20)->nullable());
        Schema::table('maintenance_reports', fn (Blueprint $table) => $table->string('coverage_type', 20)->nullable());

        Schema::create('maintenance_visit_classifications', function (Blueprint $table) {
            $table->foreignId('visit_id')->constrained('maintenance_visits')->cascadeOnDelete();
            $table->foreignId('visit_type_id')->constrained('maintenance_visit_types')->restrictOnDelete();
            $table->primary(['visit_id', 'visit_type_id']);
        });
        DB::table('maintenance_visits')->whereNotNull('visit_type_id')->orderBy('id')->chunkById(200, function ($visits) {
            DB::table('maintenance_visit_classifications')->insert($visits->map(fn ($visit) => [
                'visit_id' => $visit->id, 'visit_type_id' => $visit->visit_type_id,
            ])->all());
        });

        Schema::create('maintenance_report_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->constrained('maintenance_reports')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_report_comments');
        Schema::dropIfExists('maintenance_visit_classifications');
        Schema::table('maintenance_reports', fn (Blueprint $table) => $table->dropColumn('coverage_type'));
        Schema::table('equipment_units', fn (Blueprint $table) => $table->dropColumn('coverage_type'));
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['execution_start_date', 'execution_end_date']));
    }
};

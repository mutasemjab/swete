<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenance_report_templates', function (Blueprint $table) {
            $table->string('machine_type', 30)->nullable();
            $table->json('form_rows')->nullable();
            $table->json('starting_materials')->nullable();
        });
        Schema::table('maintenance_report_template_fields', function (Blueprint $table) {
            $table->string('field_key', 150)->nullable();
            $table->string('section', 100)->nullable();
            $table->text('default_answer')->nullable();
        });
        Schema::table('maintenance_reports', function (Blueprint $table) {
            $table->json('form_definition')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('maintenance_reports', fn (Blueprint $table) => $table->dropColumn('form_definition'));
        Schema::table('maintenance_report_template_fields', fn (Blueprint $table) => $table->dropColumn(['field_key', 'section', 'default_answer']));
        Schema::table('maintenance_report_templates', function (Blueprint $table) {
            $table->dropColumn(['machine_type', 'form_rows', 'starting_materials']);
        });
    }
};

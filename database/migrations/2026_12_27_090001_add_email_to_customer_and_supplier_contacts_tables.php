<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_contacts', function (Blueprint $table) {
            $table->string('email', 150)->nullable()->after('phone');
        });

        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->string('email', 150)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('customer_contacts', function (Blueprint $table) {
            $table->dropColumn('email');
        });

        Schema::table('supplier_contacts', function (Blueprint $table) {
            $table->dropColumn('email');
        });
    }
};

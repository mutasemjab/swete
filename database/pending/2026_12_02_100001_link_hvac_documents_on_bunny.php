<?php

// Intentionally outside database/migrations: normal deployments do not execute this.
// Run only when the database owner chooses to link the verified Bunny uploads.
use App\Support\MaintenanceDocumentFileLinks;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $manifest = json_decode(file_get_contents(__DIR__.'/data/hvac-documents-20261129.json'), true, 512, JSON_THROW_ON_ERROR);
        app(MaintenanceDocumentFileLinks::class)->apply($manifest);
    }

    public function down(): void
    {
        throw new RuntimeException('Document links and uploaded files must be retained. Reversal requires a separate reviewed change.');
    }
};

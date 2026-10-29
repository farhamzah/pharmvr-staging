<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vr_sessions', function (Blueprint $table) {
            $table->timestamp('completion_verified_at')->nullable();
            $table->json('completion_facts_json')->nullable();
            $table->string('score_provenance', 100)->nullable();
        });
    }

    public function down(): void
    {
        // Preserve verification/provenance facts on rollback. Roll back application
        // traffic separately; removing these columns requires a reviewed data-retention plan.
        throw new LogicException('PHVR-002 verification facts must be preserved; use the application rollback runbook.');
    }
};

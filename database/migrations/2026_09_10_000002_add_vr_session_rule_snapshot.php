<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vr_sessions', function (Blueprint $table) {
            $table->json('completion_rule_snapshot')->nullable();
            $table->string('completion_rule_hash', 64)->nullable();
            $table->timestamp('completion_rule_captured_at')->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve PHVR-002A session rule snapshots; use application rollback only.');
    }
};

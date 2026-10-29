<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            // No source FK: a captured attempt must retain its identity independently.
            $table->unsignedBigInteger('context_module_id')->nullable()->after('assessment_id');
            $table->string('context_assessment_type', 20)->nullable()->after('context_module_id');
            $table->index(
                ['context_module_id', 'context_assessment_type'],
                'assessment_attempts_context_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->dropIndex('assessment_attempts_context_index');
            $table->dropColumn(['context_module_id', 'context_assessment_type']);
        });
    }
};

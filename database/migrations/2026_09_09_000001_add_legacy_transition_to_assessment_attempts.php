<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            // Additive provenance only. The legacy attempt and its historical facts remain intact.
            $table->timestamp('superseded_at')->nullable()->after('completed_at');
            $table->unsignedBigInteger('superseded_by_attempt_id')->nullable()->after('superseded_at');
            $table->index(
                ['user_id', 'assessment_id', 'status', 'superseded_at'],
                'assessment_attempts_resumable_lookup_index'
            );
        });
    }

    public function down(): void
    {
        // InnoDB may replace its implicit user_id FK index with the composite
        // resumable index. Restore a supporting index before removing it.
        if (Schema::getConnection()->getDriverName() === 'mysql'
            && ! Schema::hasIndex('assessment_attempts', ['user_id'])) {
            Schema::table('assessment_attempts', function (Blueprint $table) {
                $table->index('user_id', 'assessment_attempts_user_id_foreign');
            });
        }

        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->dropIndex('assessment_attempts_resumable_lookup_index');
            $table->dropColumn(['superseded_at', 'superseded_by_attempt_id']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->unsignedSmallInteger('snapshot_version')->nullable()->after('assessment_id');
            $table->string('snapshot_status', 32)->nullable()->after('snapshot_version');
            $table->json('scoring_config_json')->nullable()->after('snapshot_status');
            $table->char('submission_fingerprint', 64)->nullable()->after('scoring_config_json');
            $table->index('snapshot_status', 'assessment_attempts_snapshot_status_index');
        });

        Schema::create('assessment_question_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_attempt_id')
                ->constrained('assessment_attempts')
                ->cascadeOnDelete();
            // Source ids are deliberately not foreign keys: the snapshot must survive bank edits/deletes.
            $table->unsignedBigInteger('original_question_id');
            $table->unsignedInteger('position');
            $table->text('question_text');
            $table->text('image_url')->nullable();
            $table->string('difficulty')->nullable();
            $table->text('explanation')->nullable();
            $table->json('options_json');
            $table->timestamps();

            $table->unique(
                ['assessment_attempt_id', 'original_question_id'],
                'assessment_snapshot_attempt_question_unique'
            );
            $table->unique(
                ['assessment_attempt_id', 'position'],
                'assessment_snapshot_attempt_position_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_question_snapshots');

        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->dropIndex('assessment_attempts_snapshot_status_index');
            $table->dropColumn([
                'snapshot_version',
                'snapshot_status',
                'scoring_config_json',
                'submission_fingerprint',
            ]);
        });
    }
};

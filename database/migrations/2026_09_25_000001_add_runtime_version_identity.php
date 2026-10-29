<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('runtime_versions', function (Blueprint $table) {
            $table->id();
            $table->string('package_key', 100);
            $table->string('package_version', 100);
            $table->string('scene_slug', 100);
            $table->string('scene_version', 100);
            $table->string('content_version_ref', 150)->nullable();
            $table->string('evidence_version_ref', 150)->nullable();
            $table->char('identity_hash', 64)->unique();
            $table->timestamp('published_at');
            $table->timestamps();
        });

        Schema::table('vr_sessions', function (Blueprint $table) {
            $table->foreignId('runtime_version_id')->nullable()
                ->constrained('runtime_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Published identities and captured session links are historical facts.
        throw new LogicException('Preserve published runtime identities and session links; use application rollback only.');
    }
};

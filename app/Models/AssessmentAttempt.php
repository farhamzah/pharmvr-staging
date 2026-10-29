<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int $assessment_id
 * @property int|null $score
 * @property int $passed
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $started_at
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property \Illuminate\Support\Carbon|null $superseded_at
 * @property int|null $superseded_by_attempt_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\UserAnswer> $answers
 * @property-read int|null $answers_count
 * @property-read \App\Models\Assessment $assessment
 * @property-read \App\Models\User $user
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt whereAssessmentId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt whereCompletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt wherePassed($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt whereScore($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt whereStartedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|AssessmentAttempt whereUserId($value)
 * @mixin \Eloquent
 */
class AssessmentAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'assessment_id',
        'context_module_id',
        'context_assessment_type',
        'snapshot_version',
        'snapshot_status',
        'scoring_config_json',
        'submission_fingerprint',
        'score',
        'passed',
        'status',
        'started_at',
        'completed_at',
        'superseded_at',
        'superseded_by_attempt_id',
    ];

    protected $casts = [
        'snapshot_version' => 'integer',
        'context_module_id' => 'integer',
        'scoring_config_json' => 'array',
        'started_at'   => 'datetime',
        'completed_at' => 'datetime',
        'superseded_at' => 'datetime',
        'superseded_by_attempt_id' => 'integer',
    ];

    /**
     * Get the user that owns the attempt.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the assessment that owns the attempt.
     */
    public function assessment()
    {
        return $this->belongsTo(Assessment::class);
    }

    /**
     * Get the answers for the attempt.
     */
    public function answers()
    {
        return $this->hasMany(UserAnswer::class);
    }

    public function questionSnapshots()
    {
        return $this->hasMany(AssessmentQuestionSnapshot::class)
            ->orderBy('position');
    }

    public function hasIntegritySnapshot(): bool
    {
        return $this->snapshot_version !== null && $this->snapshot_status === 'captured';
    }

    public function snapshotPassingScore(): ?int
    {
        $score = $this->scoring_config_json['passing_score'] ?? null;

        return $score === null ? null : (int) $score;
    }

    public function integrityState(): string
    {
        if (! $this->hasIntegritySnapshot()) {
            if ($this->isSupersededLegacyAttempt()) {
                return 'legacy_superseded';
            }

            return $this->hasSnapshotEvidence()
                ? 'captured_incomplete'
                : 'legacy_unknown';
        }

        $config = $this->scoring_config_json ?? [];
        $expectedCount = (int) ($config['question_count'] ?? 0);
        $type = $this->context_assessment_type;
        $snapshots = $this->relationLoaded('questionSnapshots')
            ? $this->questionSnapshots
            : $this->questionSnapshots()->get();

        if ($this->context_module_id === null
            || ! in_array($type, ['pretest', 'posttest'], true)
            || (int) ($config['module_id'] ?? 0) !== $this->context_module_id
            || ($config['assessment_type'] ?? null) !== $type
            || $expectedCount < 1
            || $this->snapshotPassingScore() === null
            || $snapshots->count() !== $expectedCount) {
            return 'captured_incomplete';
        }

        foreach ($snapshots as $snapshot) {
            $options = collect($snapshot->options_json ?? []);
            if ($options->isEmpty()
                || $options->where('is_correct', true)->count() !== 1
                || $options->contains(fn (array $option) => ! isset($option['id'], $option['option_text']))) {
                return 'captured_incomplete';
            }
        }

        $snapshotsByQuestion = $snapshots->keyBy('original_question_id');
        $answers = $this->relationLoaded('answers') ? $this->answers : $this->answers()->get();
        foreach ($answers as $answer) {
            $snapshot = $snapshotsByQuestion->get($answer->question_id);
            if (! $snapshot || ! $snapshot->option((int) $answer->option_id)) {
                return 'captured_incomplete';
            }
        }

        return 'captured_complete';
    }

    public function hasSnapshotEvidence(): bool
    {
        if ($this->snapshot_version !== null
            || $this->snapshot_status !== null
            || $this->scoring_config_json !== null
            || $this->context_module_id !== null
            || $this->context_assessment_type !== null) {
            return true;
        }

        return $this->relationLoaded('questionSnapshots')
            ? $this->questionSnapshots->isNotEmpty()
            : $this->questionSnapshots()->exists();
    }

    public function isSupersededLegacyAttempt(): bool
    {
        return ! $this->hasIntegritySnapshot()
            && $this->superseded_at !== null
            && $this->superseded_by_attempt_id !== null;
    }

    public function snapshotModuleSummary(): ?array
    {
        if (! $this->hasIntegritySnapshot() || $this->context_module_id === null) {
            return null;
        }

        return [
            'id' => $this->context_module_id,
            'slug' => $this->scoring_config_json['module_slug'] ?? null,
            'title' => $this->scoring_config_json['module_title'] ?? null,
        ];
    }
}

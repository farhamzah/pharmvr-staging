<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use Carbon\Exceptions\InvalidFormatException;

class AssessmentResultDiscovery
{
    /**
     * A read-only hint, never a substitute for result-endpoint authorization.
     *
     * @return array{attempt_id: int, status: string, attempt_number: int}|null
     */
    public function latestCompletedResult(Assessment $assessment, int $userId): ?array
    {
        $candidates = $assessment->attempts()
            ->where('user_id', $userId)
            ->where('context_module_id', $assessment->module_id)
            ->where('context_assessment_type', $assessment->type->value)
            ->whereNull('superseded_at')
            ->whereIn('status', ['completed', 'failed'])
            ->whereNotNull('started_at')
            ->whereNotNull('completed_at')
            ->whereBetween('score', [0, 100])
            ->whereNotNull('passed')
            ->whereNotNull('snapshot_version')
            ->where('snapshot_status', 'captured')
            ->with(['questionSnapshots', 'answers'])
            ->orderByDesc('completed_at')
            ->orderByDesc('id');

        // Check older candidates too when the newest final record is unreadable.
        foreach ($candidates->lazy(100) as $attempt) {
            if (! $this->hasReadableResult($attempt)) {
                continue;
            }

            return [
                'attempt_id' => (int) $attempt->id,
                'status' => $attempt->status,
                // Same ordinal as AttemptResource, including earlier nonfinal/legacy attempts.
                'attempt_number' => $assessment->attempts()
                    ->where('user_id', $userId)
                    ->where('id', '<=', $attempt->id)
                    ->count(),
            ];
        }

        return null;
    }

    private function hasReadableResult(AssessmentAttempt $attempt): bool
    {
        try {
            if (trim((string) $attempt->getRawOriginal('started_at')) === ''
                || trim((string) $attempt->getRawOriginal('completed_at')) === '') {
                return false;
            }

            return $attempt->completed_at->greaterThanOrEqualTo($attempt->started_at)
                && $attempt->integrityState() === 'captured_complete';
        } catch (InvalidFormatException|\TypeError|\ValueError) {
            // Malformed persisted dates/snapshot shapes are unavailable, not repaired.
            // Database/transport failures are deliberately not swallowed.
            return false;
        }
    }
}

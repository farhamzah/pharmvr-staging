<?php

namespace App\Services;

use App\Models\RuntimeVersion;
use App\Models\VrSession;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Server-controlled registry. No client route publishes or binds identities. */
class RuntimeVersionService
{
    private const FIELDS = [
        'package_key', 'package_version', 'scene_slug', 'scene_version',
        'content_version_ref', 'evidence_version_ref',
    ];

    public function hash(array $identity): string
    {
        $canonical = [];
        foreach (self::FIELDS as $field) {
            $value = $identity[$field] ?? null;
            if ($value !== null && (! is_string($value) || trim($value) === '')) {
                throw new LogicException("Invalid runtime identity field: {$field}.");
            }
            if (! in_array($field, ['content_version_ref', 'evidence_version_ref'], true) && $value === null) {
                throw new LogicException("Missing runtime identity field: {$field}.");
            }
            $canonical[$field] = $value;
        }

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public function publish(array $identity): RuntimeVersion
    {
        $fields = array_intersect_key($identity, array_flip(self::FIELDS));
        $hash = $this->hash($fields);
        return RuntimeVersion::firstOrCreate(['identity_hash' => $hash], $fields + ['published_at' => now()]);
    }

    public function bindSession(VrSession $session, RuntimeVersion $version): VrSession
    {
        if (! $version->exists || $version->getKey() === null
            || $version->identity_hash !== $this->hash($version->getAttributes())) {
            throw new LogicException('Only a persisted published runtime identity can be captured.');
        }
        return DB::transaction(function () use ($session, $version) {
            $locked = VrSession::query()->lockForUpdate()->findOrFail($session->id);
            if ($locked->runtime_version_id !== null) {
                if ($locked->runtime_version_id !== $version->id) {
                    throw new LogicException('Captured runtime identity cannot change.');
                }
                return $locked;
            }
            if ($locked->scene?->slug !== $version->scene_slug
                || ! in_array($locked->session_status, ['starting', 'playing'], true)
                || $locked->completed_at !== null || $version->published_at === null
                || $locked->completion_rule_snapshot === null
                || $locked->completion_rule_hash === null
                || $locked->completion_rule_captured_at === null) {
                throw new LogicException('Runtime identity must match an active session scene.');
            }
            $locked->runtime_version_id = $version->id;
            $locked->save();
            return $locked;
        });
    }
}

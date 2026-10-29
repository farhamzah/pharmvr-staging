<?php

namespace App\Services;

use App\Exceptions\AssessmentIntegrityException;
use App\Models\Assessment;
use App\Models\Scene;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class AssessmentConfigurationService
{
    private const WRITABLE_FIELDS = [
        'title',
        'description',
        'type',
        'status',
        'passing_score',
        'number_of_questions_to_take',
        'time_limit_minutes',
        'randomize_questions',
        'randomize_options',
        'module_id',
    ];

    public function update(Assessment $assessment, array $data): Assessment
    {
        return DB::transaction(function () use ($assessment, $data) {
            /** @var Assessment $locked */
            $locked = Assessment::query()
                ->whereKey($assessment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (array_key_exists('scene_id', $data) && $data['scene_id'] !== null) {
                $data['module_id'] = Scene::query()
                    ->whereKey($data['scene_id'])
                    ->value('training_module_id');
            }

            $attributes = Arr::only($data, self::WRITABLE_FIELDS);
            $targetModuleId = (int) ($attributes['module_id'] ?? $locked->module_id);
            $targetType = (string) ($attributes['type'] ?? $locked->type->value);
            $changesStructure = $targetModuleId !== (int) $locked->module_id
                || $targetType !== $locked->type->value;

            if ($changesStructure && $locked->attempts()->exists()) {
                throw new AssessmentIntegrityException(
                    'Assessment module and type are locked after the first attempt starts.',
                    409
                );
            }

            if (Assessment::query()
                ->where('module_id', $targetModuleId)
                ->where('type', $targetType)
                ->whereKeyNot($locked->id)
                ->exists()) {
                throw new AssessmentIntegrityException(
                    'An assessment with this module and type already exists.'
                );
            }

            $locked->fill($attributes);
            $locked->save();

            return $locked->refresh();
        });
    }
}

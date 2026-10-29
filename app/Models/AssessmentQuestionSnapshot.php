<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentQuestionSnapshot extends Model
{
    protected $fillable = [
        'assessment_attempt_id',
        'original_question_id',
        'position',
        'question_text',
        'image_url',
        'difficulty',
        'explanation',
        'options_json',
    ];

    protected $casts = [
        'original_question_id' => 'integer',
        'position' => 'integer',
        'options_json' => 'array',
    ];

    public function attempt()
    {
        return $this->belongsTo(AssessmentAttempt::class, 'assessment_attempt_id');
    }

    public function option(int $originalOptionId): ?array
    {
        foreach ($this->options_json ?? [] as $option) {
            if ((int) ($option['id'] ?? 0) === $originalOptionId) {
                return $option;
            }
        }

        return null;
    }

    public function correctOption(): ?array
    {
        foreach ($this->options_json ?? [] as $option) {
            if (($option['is_correct'] ?? false) === true) {
                return $option;
            }
        }

        return null;
    }

    public function participantPayload(?int $selectedOptionId = null): array
    {
        return [
            'id' => $this->original_question_id,
            'question_number' => $this->position,
            'question_text' => $this->question_text,
            'image_url' => $this->image_url,
            'explanation' => null,
            'selected_option_id' => $selectedOptionId,
            'options' => collect($this->options_json ?? [])->map(fn (array $option) => [
                'id' => (int) $option['id'],
                'option_label' => $option['option_key'] ?? '',
                'option_text' => $option['option_text'],
            ])->values()->all(),
        ];
    }
}

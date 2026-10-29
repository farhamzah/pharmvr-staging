<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class RuntimeVersion extends Model
{
    protected $guarded = [];

    protected $casts = ['published_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A published runtime identity is immutable.'));
        static::deleting(fn () => throw new LogicException('A published runtime identity cannot be deleted.'));
    }

    public function sessions()
    {
        return $this->hasMany(VrSession::class);
    }
}

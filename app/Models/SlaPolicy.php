<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SlaPolicy extends Model
{
    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    protected $fillable = ['name', 'timezone', 'business_days', 'day_start', 'day_end', 'warning_percent', 'is_default'];

    protected function casts(): array
    {
        return [
            'business_days' => 'array',
            'is_default' => 'boolean',
            'warning_percent' => 'integer',
        ];
    }

    public function targets(): HasMany
    {
        return $this->hasMany(SlaPolicyTarget::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function targetFor(string $priority): SlaPolicyTarget
    {
        return $this->targets->firstWhere('priority', $priority)
            ?? $this->targets()->where('priority', $priority)->firstOrFail();
    }

    public static function default(): self
    {
        return self::query()->where('is_default', true)->first()
            ?? self::query()->orderBy('id')->firstOrFail();
    }
}

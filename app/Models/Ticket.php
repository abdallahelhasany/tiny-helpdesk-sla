<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUSES = [self::STATUS_OPEN, self::STATUS_RESOLVED];

    protected $fillable = [
        'number', 'subject', 'requester_id', 'assignee_id', 'sla_policy_id', 'priority', 'status',
        'response_target_minutes', 'resolution_target_minutes', 'response_due_at', 'resolution_due_at',
        'first_response_at', 'first_responder_id', 'response_elapsed_seconds', 'resolution_started_at',
        'resolution_consumed_seconds', 'resolved_at', 'reopened_count', 'response_warned_at',
        'response_breached_at', 'resolution_warned_at', 'resolution_breached_at',
    ];

    protected function casts(): array
    {
        return [
            'response_due_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'first_response_at' => 'datetime',
            'resolution_started_at' => 'datetime',
            'resolved_at' => 'datetime',
            'response_warned_at' => 'datetime',
            'response_breached_at' => 'datetime',
            'resolution_warned_at' => 'datetime',
            'resolution_breached_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function firstResponder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'first_responder_id');
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(SlaPolicy::class, 'sla_policy_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TicketEvent::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function hasBreached(): bool
    {
        return $this->response_breached_at !== null || $this->resolution_breached_at !== null;
    }

    /** Replies a given viewer is allowed to see: customers never see internal notes. */
    public function visibleRepliesFor(User $viewer)
    {
        return $this->replies()->with('author')
            ->when(! $viewer->isStaff(), fn (Builder $q) => $q->where('is_internal', false))
            ->get();
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isStaff() ? $query : $query->where('requester_id', $user->id);
    }

    public function scopeBreached(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNotNull('response_breached_at')->orWhereNotNull('resolution_breached_at'));
    }

    /** Warned on a running clock but not yet breached on any clock. */
    public function scopeAtRisk(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN)
            ->whereNull('response_breached_at')->whereNull('resolution_breached_at')
            ->where(fn (Builder $q) => $q->whereNotNull('response_warned_at')->orWhereNotNull('resolution_warned_at'));
    }
}

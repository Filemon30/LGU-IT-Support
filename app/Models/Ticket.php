<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Ticket extends Model
{
    use HasFactory;

    protected $table = 'tickets';

    protected $primaryKey = 'ticket_id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $fillable = [
        'ticket_ref_num',
        'requester_id',
        'requesters_name',
        'issue_id',
        'description',
        'priority_level_id',
        'assigned_to',
        'ticket_status',
        'resolved_at',
        'cancelled_at',
    ];

    protected $casts = [
        'resolved_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => static::invalidateStatistics());
        static::deleted(fn () => static::invalidateStatistics());
    }

    public static function rememberStatistics(string $key, Closure $calculate, ?string $period = null): mixed
    {
        $version = Cache::get('ticket-statistics.version', 'initial');
        $key = 'ticket-statistics.'.$key;
        $entry = Cache::get($key);
        if ($entry && $entry['version'] === $version && $entry['period'] === $period) {
            return $entry['value'];
        }

        $value = $calculate();
        Cache::put($key, compact('version', 'period', 'value'), 30);

        return $value;
    }

    public static function invalidateStatistics(): void
    {
        DB::afterCommit(fn () => Cache::put('ticket-statistics.version', Str::random(20), now()->addDay()));
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Requester::class, 'requester_id', 'requester_id');
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class, 'issue_id', 'issue_id');
    }

    public function priority(): BelongsTo
    {
        return $this->belongsTo(PriorityLevel::class, 'priority_level_id', 'priority_level_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to', 'user_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TicketAssignment::class, 'ticket_id', 'ticket_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(TicketStatusHistory::class, 'ticket_id', 'ticket_id');
    }

    public function latestReassignment(): HasOne
    {
        return $this->hasOne(TicketStatusHistory::class, 'ticket_id')->ofMany(
            ['history_id' => 'max'],
            fn ($history) => $history->where('new_status', 'Request Reassignment'),
        );
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class, 'ticket_id', 'ticket_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class, 'ticket_id', 'ticket_id');
    }
}

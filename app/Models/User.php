<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class User extends Model
{
    use HasFactory;

    public const ARCHIVE_RETENTION_DAYS = 30;

    protected $table = 'users';

    protected $primaryKey = 'user_id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $fillable = [
        'staff_ref_num',
        'role_id',
        'user_info_id',
        'user_acc_id',
        'status',
    ];

    protected $casts = [
        'role_id' => 'integer',
        'user_info_id' => 'integer',
        'user_acc_id' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id', 'role_id');
    }

    public function information(): HasOne
    {
        return $this->hasOne(UserInformation::class, 'user_info_id', 'user_info_id');
    }

    public function account(): HasOne
    {
        return $this->hasOne(UserAccount::class, 'user_acc_id', 'user_acc_id');
    }

    public function changeAccountStatus(string $status): void
    {
        DB::transaction(function () use ($status) {
            if ($status !== 'Active') {
                $this->account()->toBase()->update([
                    'active_session_hash' => null,
                    'active_session_last_activity' => null,
                ]);
            }

            $this->update(['status' => $status]);
        });
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assigned_to', 'user_id');
    }

    public function createdKnowledge(): HasMany
    {
        return $this->hasMany(KnowledgeBase::class, 'created_by', 'user_id');
    }

    public function updatedKnowledge(): HasMany
    {
        return $this->hasMany(KnowledgeBase::class, 'updated_by', 'user_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class, 'user_id', 'user_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id', 'user_id');
    }

    public function adminTransactions(): HasMany
    {
        return $this->hasMany(AdminTransaction::class, 'handled_by', 'user_id');
    }

    public function getArchiveRemainingDaysAttribute(): int
    {
        $expiresAt = $this->updated_at->copy()->addDays(self::ARCHIVE_RETENTION_DAYS);

        return max(0, min(self::ARCHIVE_RETENTION_DAYS, (int) ceil(now()->diffInSeconds($expiresAt, false) / 86400)));
    }

    public function scopeExpiredStaff(Builder $query): Builder
    {
        return $query->where('status', 'Soft Delete')
            ->where('updated_at', '<=', now()->subDays(self::ARCHIVE_RETENTION_DAYS));
    }

    public static function purgeExpiredStaff(): int
    {
        $deleted = 0;

        static::query()->expiredStaff()->select('user_id')->chunkById(100, function ($staff) use (&$deleted) {
            foreach ($staff as $candidate) {
                $deleted += DB::transaction(function () use ($candidate) {
                    // Re-check under a lock so a concurrently restored account survives.
                    $user = static::query()->expiredStaff()->whereKey($candidate->user_id)->lockForUpdate()->first();

                    if (! $user) {
                        return 0;
                    }

                    // Explicitly detach references, including legacy tables with no FK.
                    foreach ([
                        'tickets' => ['assigned_to'],
                        'ticket_assignments' => ['assigned_to', 'assigned_by'],
                        'ticket_status_history' => ['changed_by'],
                        'ticket_comments' => ['user_id'],
                        'ticket_attachments' => ['uploaded_by'],
                        'admin_transactions' => ['handled_by'],
                        'knowledge_base' => ['created_by', 'updated_by'],
                    ] as $table => $columns) {
                        foreach ($columns as $column) {
                            DB::table($table)->where($column, $user->user_id)->update([$column => null]);
                        }
                    }

                    $user->notifications()->delete();
                    DB::table('sessions')->where('user_id', $user->user_id)->delete();
                    $accountId = $user->user_acc_id;
                    $informationId = $user->user_info_id;
                    $user->delete();
                    Ticket::invalidateStatistics();
                    UserAccount::whereKey($accountId)->delete();
                    UserInformation::whereKey($informationId)->delete();

                    return 1;
                });
            }
        }, 'user_id');

        return $deleted;
    }
}

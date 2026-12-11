<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\Request;

class UserAccount extends Model
{
    use HasFactory;

    private const SIGN_IN_CONFIRMATION_SECONDS = 60;

    protected $table = 'user_accounts';

    protected $primaryKey = 'user_acc_id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $fillable = [
        'email',
        'password_hash',
        'last_login_at',
    ];

    protected $casts = [
        'last_login_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    protected $hidden = [
        'password_hash',
        'active_session_hash',
    ];

    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'user_acc_id', 'user_acc_id');
    }

    public static function sessionHash(string $token, Request $request): string
    {
        return hash('sha256', $token."\0".$request->userAgent());
    }

    public static function sessionCutoff(int $timestamp): int
    {
        return $timestamp - (60 * config('session.lifetime'));
    }

    public function scopeWithActiveSession(Builder $query, CarbonInterface $now): Builder
    {
        $cutoff = self::sessionCutoff($now->timestamp);
        $confirmationCutoff = $now->copy()->subSeconds(min(self::SIGN_IN_CONFIRMATION_SECONDS, config('session.lifetime') * 60));

        return $query->whereNotNull('active_session_hash')
            ->where(fn (Builder $session) => $session
                ->where(fn (Builder $active) => $active->whereNotNull('active_session_last_activity')
                    ->where('active_session_last_activity', '>', $cutoff))
                ->orWhere(fn (Builder $pending) => $pending->whereNull('active_session_last_activity')
                    ->whereNotNull('last_login_at')
                    ->where('last_login_at', '>', $confirmationCutoff)));
    }

    public function scopeForCurrentSession(Builder $query, Request $request): Builder
    {
        $session = $request->session();
        $token = $session->get('active_session_token');

        return $query->whereKey($session->get('user_acc_id'))
            ->where('active_session_hash', is_string($token) ? self::sessionHash($token, $request) : null)
            ->whereNotNull('active_session_hash');
    }
}

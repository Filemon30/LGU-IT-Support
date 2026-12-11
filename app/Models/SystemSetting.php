<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    protected $table = 'system_settings';

    protected $primaryKey = 'setting_id';

    protected $fillable = ['setting_id', 'system_name', 'timezone', 'date_format', 'ticket_alerts', 'alert_sound'];

    protected $attributes = [
        'system_name' => 'City of Biringan EnchantaTech',
        'timezone' => 'Asia/Manila',
        'date_format' => 'mdy',
        'ticket_alerts' => true,
        'alert_sound' => false,
    ];

    protected $casts = ['ticket_alerts' => 'boolean', 'alert_sound' => 'boolean'];

    public static function current(): self
    {
        $attributes = Cache::memo()->remember('system-settings.current', 300, function () {
            if (! Schema::hasTable('system_settings')) {
                return null;
            }

            return static::find(1)?->getAttributes() ?? [];
        });

        return $attributes ? (new static)->newFromBuilder($attributes) : new static;
    }

    protected static function booted(): void
    {
        $invalidate = fn () => DB::afterCommit(fn () => Cache::memo()->forget('system-settings.current'));
        static::saved($invalidate);
        static::deleted($invalidate);
    }

    public function formatDate(?CarbonInterface $date): string
    {
        $format = match ($this->date_format) {
            'dmy' => 'd/m/Y',
            'ymd' => 'Y-m-d',
            default => 'm/d/Y',
        };

        return $date?->copy()->setTimezone($this->timezone)->format($format.' h:i A') ?? 'Not available';
    }
}

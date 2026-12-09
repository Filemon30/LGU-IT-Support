<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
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
        if (! Schema::hasTable('system_settings')) {
            return new static;
        }

        return static::find(1) ?? new static;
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

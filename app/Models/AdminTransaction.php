<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminTransaction extends Model
{
    use HasFactory;

    protected $table = 'admin_transactions';

    protected $primaryKey = 'admin_transaction_id';

    public $incrementing = true;

    protected $keyType = 'int';

    // Let Laravel write created_at in the application timezone instead of
    // relying on the database server clock, which may run in UTC.
    public $timestamps = true;

    public const UPDATED_AT = null;

    protected $fillable = [
        'admin_transaction_ref',
        'handled_by',
        'action_type',
        'entity_type',
        'entity_id',
        'description',
        'old_values',
        'new_values',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by', 'user_id');
    }
}

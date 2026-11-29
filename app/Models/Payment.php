<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use HasFactory;

    public const METHOD_CASH = 'CASH';

    public const METHOD_KHQR = 'KHQR';

    public const STATUS_PENDING = 'PENDING';

    public const STATUS_PAID = 'PAID';

    public const STATUS_FAILED = 'FAILED';

    public const STATUS_EXPIRED = 'EXPIRED';

    public const STATUS_CANCELLED = 'CANCELLED';

    public const STATUS_REFUND_PENDING = 'REFUND_PENDING';

    public const STATUS_REFUNDED = 'REFUNDED';

    public const STATUS_REVERSED = 'REVERSED';

    public const STATUS_REVIEW = 'REVIEW';

    protected $fillable = [
        'sale_id',
        'payment_method',
        'amount_due',
        'amount_paid',
        'cash_received',
        'change_amount',
        'payment_status',
        'provider',
        'transaction_ref',
        'provider_transaction_id',
        'qr_payload',
        'qr_md5',
        'expires_at',
        'paid_at',
        'refund_ref',
        'refunded_at',
    ];

    protected $casts = [
        'amount_due' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'cash_received' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}

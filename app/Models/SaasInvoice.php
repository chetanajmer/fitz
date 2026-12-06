<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Platform → gym invoice. Not tenant-scoped via global scope: access is controlled by
 * policy (gym admins may only view their own gym's invoices).
 */
class SaasInvoice extends Model
{
    protected $fillable = ['notes'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'issued_on' => 'date',
            'due_on' => 'date',
            'rate_per_member' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'adjustment' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'status' => InvoiceStatus::class,
            'meta' => 'array',
        ];
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SaasPayment::class)->orderByDesc('paid_at');
    }

    public function balance(): float
    {
        if ($this->status === InvoiceStatus::Void) {
            return 0;
        }

        return max(0, round((float) $this->total - (float) $this->amount_paid, 2));
    }

    /** Billed a flat monthly fee rather than per active member. */
    public function isFlatFee(): bool
    {
        return ($this->meta['pricing'] ?? null) === 'flat';
    }

    /** Charged for part of the month only (the free trial ended, or the gym registered, during it). */
    public function isProrated(): bool
    {
        return isset($this->meta['billed_days'], $this->meta['period_days']) && $this->meta['billed_days'] < $this->meta['period_days'];
    }

    /** "₹999 / month" for a flat fee, otherwise the rate per active member. */
    public function rateLabel(): string
    {
        return $this->isFlatFee() ? money((float) ($this->meta['monthly_fee'] ?? 0)).' / month' : money($this->rate_per_member);
    }

    /** e.g. "17 of 31 days (from 15 Dec)" for a part month, otherwise null. */
    public function billedPeriodLabel(): ?string
    {
        if (! $this->isProrated()) {
            return null;
        }

        $from = isset($this->meta['billed_from']) ? ' (from '.Carbon::parse($this->meta['billed_from'])->format('d M').')' : '';

        return $this->meta['billed_days'].' of '.$this->meta['period_days'].' days'.$from;
    }

    public function isOverdue(): bool
    {
        return $this->balance() > 0 && $this->due_on->isPast();
    }

    public function scopeOutstanding($query)
    {
        return $query->whereIn('status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value]);
    }
}

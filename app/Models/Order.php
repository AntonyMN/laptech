<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'user_id',
        'items', // array of products with price/qty
        'total',
        'status', // pending, paid, shipped, delivered, cancelled
        'shipping_address',
    ];

    protected $casts = [
        'items' => 'array',
        'shipping_address' => 'array',
        'total' => 'decimal:2',
    ];

    protected $appends = [
        'total_paid',
        'balance_due',
        'payment_status',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class)->latest('paid_at');
    }

    public function getTotalPaidAttribute(): float
    {
        // If payments relation is already loaded, use collection sum to avoid extra queries
        if ($this->relationLoaded('payments')) {
            return (float) $this->payments->where('status', 'completed')->sum('amount');
        }

        return (float) $this->payments()->where('status', 'completed')->sum('amount');
    }

    public function getBalanceDueAttribute(): float
    {
        return max(0, round((float) $this->total - $this->total_paid, 2));
    }

    public function getPaymentStatusAttribute(): string
    {
        $paid = $this->total_paid;
        $total = (float) $this->total;

        if ($paid >= $total && $total > 0) {
            return 'paid';
        }

        if ($paid > 0) {
            return 'partially_paid';
        }

        return 'unpaid';
    }
}

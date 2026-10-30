<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quote extends Model
{
    use \App\Models\Concerns\Auditable;

    protected $fillable = [
        'service_id',
        'user_id',
        'name',
        'email',
        'phone',
        'details',
        'status', // pending, responded, closed
        'response_notes',
        'estimated_amount',
        'responded_at',
        'responded_by',
    ];

    protected $casts = [
        'estimated_amount' => 'decimal:2',
        'responded_at' => 'datetime',
    ];

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function respondedBy()
    {
        return $this->belongsTo(User::class, 'responded_by');
    }
}

<?php

namespace App\Models;

use App\Observers\AccountLinkRequestObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
#[observedBy(AccountLinkRequestObserver::class)]
class AccountLinkRequest extends Model
{
    protected $fillable = [
        'user_id', 'type', 'patient_id', 'first_name', 'last_name', 'birth_date',
        'phone_number', 'email', 'status', 'reject_reason', 'handled_by',
    ];

    protected function casts(): array
    {
        return ['birth_date' => 'date'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }
}

<?php

namespace App\Models;

use App\Observers\BookingRequestObserver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
#[observedBy(BookingRequestObserver::class)]
class BookingRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['preferred_date' => 'date'];
    }

    public function service() { return $this->belongsTo(Service::class); }
    public function requestedDentist() { return $this->belongsTo(Dentist::class, 'requested_dentist_id'); }
    public function appointment() { return $this->belongsTo(Appointment::class); }
    public function user() { return $this->belongsTo(User::class); }
}

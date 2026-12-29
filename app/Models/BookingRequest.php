<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
}

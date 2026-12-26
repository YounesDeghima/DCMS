<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Treatment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'patient_id',
        'dentist_id',
        'appointment_id',
        'service_id',
        'notes',
        'price',
        'preformed_at',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'preformed_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function dentist(): BelongsTo
    {
        return $this->belongsTo(Dentist::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}

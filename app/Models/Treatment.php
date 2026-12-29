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
        'status',
        'is_urgent',
        'invoice_id',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'is_urgent' => 'boolean',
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

    public function visits(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Appointment::class)->orderBy('starts_at');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}

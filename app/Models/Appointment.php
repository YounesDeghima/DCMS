<?php

namespace App\Models;

use App\Observers\AppointmentObserver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;

#[ObservedBy(AppointmentObserver::class)]
class Appointment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'patient_id',
        'dentist_id',
        'service_id',
        'starts_at',
        'ends_at',
        'status',
        'source',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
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

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function treatments(): HasMany
    {
        return $this->hasMany(Treatment::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function linkedTreatments(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Treatment::class);
    }

    // Nothing recorded for this appointment, so the booked service is what was done
    public function recordTreatment(): void
    {
        $recorded = Treatment::where('appointment_id', $this->id)
            ->orWhereHas('visits', fn ($v) => $v->whereKey($this->id))
            ->exists();

        if ($recorded) {
            return;
        }

        Treatment::create([
            'patient_id' => $this->patient_id,
            'dentist_id' => $this->dentist_id,
            'appointment_id' => $this->id,
            'service_id' => $this->service_id,
            'notes' => $this->notes ?? '',
            'price' => $this->service->price,
            'preformed_at' => now(),
            'is_urgent' => false,
        ]);
    }
    public function removeRecordedTreatment(): void
    {
        $this->treatments()
            ->whereNull('invoice_id')        // never touch billed work
            ->where('status', 'in_progress') // or finished work
            ->whereDoesntHave('visits')      // keeps the ones added from the patient record
            ->delete();
    }
}

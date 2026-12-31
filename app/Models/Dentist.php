<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dentist extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'specialty',
        'color',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workingHours(): HasMany
    {
        return $this->hasMany(WorkingHour::class);
    }

    public function timeOff(): HasMany
    {
        return $this->hasMany(TimeOff::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function treatments(): HasMany
    {
        return $this->hasMany(Treatment::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function getNameAttribute(): string
    {
        return 'Dr. '.$this->user->first_name.' '.$this->user->last_name;
    }
    public function hasRecords(): bool
    {
        return $this->appointments()->exists()
            || $this->treatments()->exists()
            || $this->prescriptions()->exists()
            || ToothRecord::withTrashed()->where('dentist_id', $this->id)->exists()
            || ClinicalNote::withTrashed()->where('dentist_id', $this->id)->exists();
    }
}

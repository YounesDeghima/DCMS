<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public $timestamps = false;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone_number',
        'password',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function patient(): HasOne
    {
        return $this->hasOne(Patient::class);
    }

    // Records this account may see: linked to it, or with its email
    public function familyPatients()
    {
        return Patient::where('user_id', $this->id);
    }

    public function dentist(): HasOne
    {
        return $this->hasOne(Dentist::class);
    }

    public function createdAppointments(): HasMany
    {
        return $this->hasMany(Appointment::class, 'created_by');
    }

    public function receivedPayments(): HasMany
    {
        return $this->hasMany(Payment::class, 'received_by');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
    public function homeRoute(): string
    {
        return match ($this->role) {
            'admin', 'dentist', 'receptionist' => 'dashboard',
            'patient' => AccountLinkRequest::where('user_id', $this->id)
                ->where('type', 'existing')->where('status', 'pending')->exists()
                ? 'pending' : 'patient.home',
            default => 'pending',
        };
    }
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn () => $this->avatar_path
            ? asset('storage/'.$this->avatar_path)
            : asset('assets/images/user/img.png'));
    }
    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->wasRecentlyCreated || $user->wasChanged('role')) {
                $user->ensurePatientRecord();
            }
        });
    }

    public function ensurePatientRecord(): void
    {

        if ($this->role !== 'patient' || Patient::where('user_id', $this->id)->exists()) {
            return;
        }

        // Link every existing record with this email
        if (Patient::where('email', $this->email)->whereNull('user_id')->update(['user_id' => $this->id])) {
            return;
        }

        Patient::create([
            'user_id' => $this->id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone_number' => $this->phone_number ?? '',
        ]);
    }
    public function hasClinicRecords(): bool
    {
        return $this->createdAppointments()->exists()
            || $this->receivedPayments()->exists()
            || $this->stockMovements()->exists()
            || (bool) $this->dentist?->hasRecords();
    }

    public function deleteAccount(): void
    {
        DB::transaction(function () {
            if ($this->dentist) {
                $this->dentist->workingHours()->delete();
                $this->dentist->timeOff()->delete();
                $this->dentist->delete();
            }

            Patient::where('user_id', $this->id)->update(['user_id' => null]);
            $this->delete();
        });
    }
}

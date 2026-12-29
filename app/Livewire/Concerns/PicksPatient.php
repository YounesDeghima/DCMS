<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

trait PicksPatient
{
    #[Url(as: 'patient')]
    public ?int $patientId = null;

    public function bootPicksPatient(): void
    {
        abort_unless(Auth::user()?->role === 'patient', 403);
    }

    // Everyone this account may see, matching first name first
    #[Computed]
    public function patients()
    {
        $user = Auth::user();

        return $user->familyPatients()->orderBy('first_name')->get()
            ->sortByDesc(fn ($p) => $p->first_name === $user->first_name)->values();
    }

    // Only ever picks from the allowed list, so a changed id shows nothing extra
    #[Computed]
    public function selected()
    {
        return $this->patients->firstWhere('id', $this->patientId);
    }

    #[Computed]
    public function patient()
    {
        return $this->selected ?? $this->patients->first();
    }

    public function pick(?int $id = null): void
    {
        $this->patientId = $id;
        unset($this->selected, $this->patient);
    }
}

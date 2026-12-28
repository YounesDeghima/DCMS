<?php

namespace App\Observers;

use App\Models\Appointment;
use App\Notifications\NewAppointment;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Auth;

class AppointmentObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Appointment $appointment): void
    {
        $this->notifyDentist($appointment);
    }

    public function updated(Appointment $appointment): void
    {
        if ($appointment->wasChanged('dentist_id')) {
            $appointment->unsetRelation('dentist');
            $this->notifyDentist($appointment);
        }
    }

    private function notifyDentist(Appointment $appointment): void
    {
        $user = $appointment->dentist?->user;

        // No need to tell dentists about what they booked themselves
        if ($user && $user->id !== Auth::id()) {
            $user->notify(new NewAppointment($appointment));
        }
    }
}

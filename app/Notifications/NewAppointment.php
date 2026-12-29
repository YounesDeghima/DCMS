<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Notifications\Notification;

class NewAppointment extends Notification
{
    public function __construct(public Appointment $appointment) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $patient = $this->appointment->patient->full_name;

        return [
            'name' => $patient,
            'text' => "New appointment: {$patient}, {$this->appointment->starts_at->format('D d M H:i')}",
            'url' => url('/schedule'), // change to your schedule page
        ];
    }
}

<?php

namespace App\Notifications;

use App\Models\BookingRequest;
use Illuminate\Notifications\Notification;

class NewBookingRequest extends Notification
{
    public function __construct(public BookingRequest $booking) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'name' => "{$this->booking->first_name} {$this->booking->last_name}",
            'text' => "New booking request from {$this->booking->first_name} {$this->booking->last_name}",
            'url' => url('/requests'), // your requests page
        ];
    }
}

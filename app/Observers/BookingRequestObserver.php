<?php

namespace App\Observers;

use App\Models\BookingRequest;
use App\Models\User;
use App\Notifications\NewBookingRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

class BookingRequestObserver
{
    /**
     * Handle the BookingRequest "created" event.
     */
    public function created(BookingRequest $bookingRequest): void
    {
       $this->notifyStaff($bookingRequest);
    }
    private function notifyStaff(BookingRequest $bookingRequest): void
    {
        $staff = User::whereIn('role', ['admin', 'receptionist'])->get();

        Notification::send($staff, new NewBookingRequest($bookingRequest));

    }

    /**
     * Handle the BookingRequest "updated" event.
     */
    public function updated(BookingRequest $bookingRequest): void
    {
        //
    }

    /**
     * Handle the BookingRequest "deleted" event.
     */
    public function deleted(BookingRequest $bookingRequest): void
    {
        //
    }

    /**
     * Handle the BookingRequest "restored" event.
     */
    public function restored(BookingRequest $bookingRequest): void
    {
        //
    }

    /**
     * Handle the BookingRequest "force deleted" event.
     */
    public function forceDeleted(BookingRequest $bookingRequest): void
    {
        //
    }
}

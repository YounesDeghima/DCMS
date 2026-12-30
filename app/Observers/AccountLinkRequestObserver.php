<?php

namespace App\Observers;

use App\Models\AccountLinkRequest;
use App\Models\User;
use App\Notifications\NewAccountLinkRequest;
use Illuminate\Support\Facades\Notification;

class AccountLinkRequestObserver
{
    /**
     * Handle the AccountLinkRequest "created" event.
     */
    public function created(AccountLinkRequest $accountLinkRequest): void
    {
        $this->notifyStaff($accountLinkRequest);
    }

    /**
     * Handle the AccountLinkRequest "updated" event.
     */
    public function notifyStaff(AccountLinkRequest $accountLinkRequest): void
    {
        $staff = User::whereIn('role', ['admin', 'receptionist'])->get();

        Notification::send($staff, new NewAccountLinkRequest($accountLinkRequest));
    }

    public function updated(AccountLinkRequest $accountLinkRequest): void
    {
        //
    }

    /**
     * Handle the AccountLinkRequest "deleted" event.
     */
    public function deleted(AccountLinkRequest $accountLinkRequest): void
    {
        //
    }

    /**
     * Handle the AccountLinkRequest "restored" event.
     */
    public function restored(AccountLinkRequest $accountLinkRequest): void
    {
        //
    }

    /**
     * Handle the AccountLinkRequest "force deleted" event.
     */
    public function forceDeleted(AccountLinkRequest $accountLinkRequest): void
    {
        //
    }
}

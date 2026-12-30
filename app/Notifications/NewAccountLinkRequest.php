<?php

namespace App\Notifications;

use App\Models\AccountLinkRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewAccountLinkRequest extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public AccountLinkRequest $accountLinkRequest)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->line('The introduction to the notification.')
            ->action('Notification Action', url('/'))
            ->line('Thank you for using our application!');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $user = $this->accountLinkRequest->user->first_name.''.$this->accountLinkRequest->user->last_name;

        if($this->accountLinkRequest->patient){

            $child = $this->accountLinkRequest->patient->first_name.''.$this->accountLinkRequest->patient->last_name;
            return [
                'name' => $child,
                'text' => "New Account Link Request: {$child}, wants to split form  {$user}",
                'url' => url('/link-requests'), // change to your schedule page
            ];
        }
        else{
            return [
                'name' => $user,
                'text' => "New Account Request: {$user}",
                'url' => url('/link-requests'), // change to your schedule page
            ];
        }



    }
}

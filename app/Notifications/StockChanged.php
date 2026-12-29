<?php

namespace App\Notifications;


use App\Models\StockMovement;
use Illuminate\Notifications\Notification;

class StockChanged extends Notification
{
    public function __construct(public StockMovement $item, public string $text) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'name' => $this->item->name,
            'text' => $this->text,
            'url' => url('/stock'), // change to your stock page
        ];
    }
}

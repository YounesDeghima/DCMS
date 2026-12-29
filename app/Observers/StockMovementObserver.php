<?php

namespace App\Observers;


use App\Models\StockMovement;
use App\Models\User;
use App\Notifications\StockChanged;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Notification;

class StockMovementObserver implements ShouldHandleEventsAfterCommit
{
    public function created(StockMovement $item): void
    {
        $this->send($item, "New stock item: {$item->name} ({$item->quantity})");
    }

    public function updated(StockMovement $item): void
    {
        if ($item->wasChanged('quantity')) {
            $this->send($item, "{$item->name} stock is now {$item->quantity}");
        }
    }

    public function deleted(StockMovement $item): void
    {
        $this->send($item, "Stock item removed: {$item->name}");
    }

    private function send(StockMovement $item, string $text): void
    {
        Notification::send(
            User::whereIn('role', ['admin', 'assistant'])->get(),
            new StockChanged($item, $text),
        );
    }
}

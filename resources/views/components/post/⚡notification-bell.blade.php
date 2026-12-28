<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    public function read(string $id)
    {
        $notification = Auth::user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return $this->redirect($notification->data['url']);
    }

    public function readAll(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }

    // Both only touch the logged-in user's own read notifications
    public function remove(string $id): void
    {
        Auth::user()->notifications()->whereNotNull('read_at')->whereKey($id)->delete();
    }

    public function clearRead(): void
    {
        Auth::user()->notifications()->whereNotNull('read_at')->delete();
    }
};
?>

@php
    $unread = auth()->user()->unreadNotifications()->count();
    $notifications = auth()->user()->notifications()->take(10)->get();
    $hasRead = auth()->user()->notifications()->whereNotNull('read_at')->exists();
    $initials = fn (string $name) => mb_strtoupper(collect(explode(' ', $name))->map(fn ($n) => mb_substr($n, 0, 1))->take(2)->implode(''));
@endphp

<div class="relative" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false" wire:poll.30s>
    <x-ui.button type="button" variant="outline" size="icon-lg" class="relative" aria-label="Toggle notifications"
                 x-on:click="open = ! open" x-bind:aria-expanded="open">
        @if ($unread)
            <span class="absolute end-0 -top-0.5 z-10 flex h-2 w-2 translate-x-1/2 rounded-full bg-orange-400 rtl:-translate-x-1/2">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-orange-400 opacity-75"></span>
            </span>
        @endif
        <x-svg.bell class="size-auto!" />
    </x-ui.button>

    <div x-show="open" style="display: none"
         class="absolute end-0 top-full z-50 mt-3 w-80 rounded-xl border border-gray-200 bg-white p-3 shadow-lg sm:w-90 dark:border-gray-700 dark:bg-[#1E2635]">
        <div class="flex items-center justify-between border-b border-gray-100 pb-3 dark:border-gray-700">
            <h5 class="text-lg font-semibold text-gray-800 dark:text-gray-200">{{ __('header.notifications.title') }}</h5>
            <button type="button" x-on:click="open = false" aria-label="Close notifications">
                <x-svg.x class="size-5" />
            </button>
        </div>

        <div class="flex justify-between gap-3">
            @if ($unread)
                <button type="button" wire:click="readAll" x-on:click.stop class="py-2 text-sm text-brand-500">Mark all as read ({{ $unread }})</button>
            @endif
            @if ($hasRead)
                <button type="button" wire:click="clearRead" x-on:click.stop class="ms-auto py-2 text-sm text-red-500">Clear read</button>
            @endif
        </div>

        <div class="max-h-96 overflow-y-auto">
            @forelse ($notifications as $item)
                <div wire:key="{{ $item->id }}" class="flex items-start">
                    <button type="button" wire:click="read('{{ $item->id }}')"
                            class="flex min-w-0 flex-1 items-start gap-3 rounded-lg p-3 text-start hover:bg-gray-100 dark:hover:bg-white/5 {{ $item->read_at ? 'opacity-60' : '' }}">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-500/10 text-sm font-semibold text-brand-500">
                        {{ $initials($item->data['name'] ?? '?') }}
                    </span>
                        <span class="block flex-1">
                        <span class="mb-1.5 block text-sm font-medium text-gray-800 dark:text-white/90">{{ $item->data['text'] }}</span>
                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $item->created_at->diffForHumans() }}</span>
                    </span>
                    </button>
                    @if ($item->read_at)
                        <button type="button" wire:click="remove('{{ $item->id }}')" x-on:click.stop aria-label="Remove notification"
                                class="p-2 text-gray-400 hover:text-red-500">✕</button>
                    @endif
                </div>
            @empty
                <p class="p-3 text-sm text-gray-500">No notifications yet.</p>
            @endforelse
        </div>

        <x-ui.button as="a" href="{{ url('/requests') }}" variant="outline" class="mt-3 w-full">
            {{ __('header.notifications.viewAll') }}
        </x-ui.button>
    </div>
</div>

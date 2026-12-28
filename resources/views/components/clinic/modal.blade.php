@props(['title', 'wide' => false])
<div class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4" wire:keydown.escape.window="$set('popup', '')">
    <div role="dialog" aria-modal="true" aria-label="{{ $title }}" x-trap.noscroll="true"
         class="max-h-full w-full {{ $wide ? 'max-w-4xl' : 'max-w-lg' }} space-y-3 overflow-y-auto rounded-2xl bg-white p-6 text-sm text-gray-700 shadow-2xl dark:bg-gray-800 dark:text-gray-300">
        <div class="flex justify-between">
            <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $title }}</h3>
            <button type="button" wire:click="$set('popup', '')" class="text-brand-500">Close</button>
        </div>
        {{ $slot }}
    </div>
</div>

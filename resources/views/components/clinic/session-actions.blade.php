@props(['id', 'next' => null])
<div class="flex flex-wrap items-center gap-2">
    <span class="{{ $next ? 'font-medium' : 'text-gray-500' }}">{{ $next ? $next->starts_at->format('d M H:i') : 'Not booked' }}</span>
    <button type="button" wire:click="plan({{ $id }}, 'book')" class="text-brand-500">Book new</button>
    <button type="button" wire:click="plan({{ $id }}, 'link')" class="text-brand-500">{{ $next ? 'Change' : 'Add to existing' }}</button>
    @if ($next)
        <button type="button" wire:click="unlink({{ $id }})" wire:confirm="Remove the link? The appointment stays booked." class="text-red-500">Remove link</button>
    @endif
</div>

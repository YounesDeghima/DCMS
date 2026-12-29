@props(['label' => null, 'placeholder' => 'yyyy-mm-dd'])

<x-ui.field>
    @if ($label)
        <x-ui.field.label>{{ $label }}</x-ui.field.label>
    @endif
    <div class="relative" wire:ignore x-data
         x-init="
            const input = $el.querySelector('input');
            const picker = window.flatpickr(input, { dateFormat: 'Y-m-d',
                allowInput: true,
                // In front of modals, which use z-index 999999
                onReady: (dates, value, fp) => fp.calendarContainer?.style.setProperty('z-index', '1000000', 'important'),
            });
            $nextTick(() => picker.setDate(input.value));
         ">
        <x-ui.input type="text" placeholder="{{ $placeholder }}" {{ $attributes->merge(['class' => 'pe-10']) }} />
        <span class="pointer-events-none absolute end-3.5 top-1/2 -translate-y-1/2 text-gray-500 dark:text-gray-400">
            <x-svg.calendar class="size-5" />
        </span>
    </div>
</x-ui.field>

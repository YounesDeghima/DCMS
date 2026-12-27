@props(['label', 'value', 'href' => null])
<x-ui.card class="gap-2">
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
    <p class="text-2xl font-semibold text-gray-800 dark:text-white/90">{{ $value }}</p>
    @if ($href) <a href="{{ $href }}" class="text-sm text-brand-500">Open</a> @endif
</x-ui.card>

@props(['title', 'text'])
<x-ui.card class="gap-2 border-dashed">
    <x-ui.badge size="sm" color="gray">Coming soon</x-ui.badge>
    <p class="font-medium text-gray-800 dark:text-white/90">{{ $title }}</p>
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $text }}</p>
</x-ui.card>

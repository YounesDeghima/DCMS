@props(['column', 'current', 'direction'])

<th class="px-4 py-3 text-start font-medium"
    aria-sort="{{ $current === $column ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}">
    <button type="button" wire:click="sortBy('{{ $column }}')" class="inline-flex items-center gap-1 font-medium">
        {{ $slot }}
        <span aria-hidden="true">{{ $current === $column ? ($direction === 'asc' ? '▲' : '▼') : '↕' }}</span>
    </button>
</th>

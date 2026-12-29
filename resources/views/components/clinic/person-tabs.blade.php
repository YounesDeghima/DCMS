@props(['patients', 'active' => null, 'all' => false])

@if ($patients->count() > 1)
    @php($people = $patients->mapWithKeys(fn ($p) => [$p->id => $p->full_name])->all())
    <div role="group" aria-label="Choose a person" class="flex gap-2 overflow-x-auto">
        @foreach (($all ? ['' => 'Everyone'] : []) + $people as $id => $name)
            @php($on = (string) $id === (string) $active)
                <button type="button" wire:key="person-{{ $id }}" wire:click="pick({{ $id === '' ? 'null' : $id }})" aria-pressed="{{ $on ? 'true' : 'false' }}"
                        class="whitespace-nowrap rounded-full border px-4 py-2 text-sm font-medium {{ $on ? 'border-brand-500 bg-brand-500 text-white' : 'border-gray-200 text-gray-600 dark:border-gray-700 dark:text-gray-300' }}">
                    {{ $name }}
                </button>
                @endforeach
    </div>
@endif

<?php

use App\Models\Patient;
use App\Models\ToothRecord;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public Patient $patient;
    #[Locked]
    public ?int $tooth = null;

    public string $set = 'adult';
    public string $condition = 'healthy';
    public string $note = '';

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'dentist'], true), 403);
    }

    public function mount(): void
    {
        $age = $this->patient->birth_date?->age;
        $this->set = $age !== null && $age < 12 ? 'child' : 'adult';
    }

    public function canEdit(): bool
    {
        return Auth::user()->role === 'dentist' && Auth::user()->dentist !== null;
    }

    // As seen by the dentist: the patient's right side is on the left
    public function rows(string $set): array
    {
        return $set === 'child'
            ? [[55, 54, 53, 52, 51, 61, 62, 63, 64, 65], [85, 84, 83, 82, 81, 71, 72, 73, 74, 75]]
            : [[18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28],
                [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38]];
    }

    #[Computed]
    public function records()
    {
        return ToothRecord::with('dentist.user')->where('patient_id', $this->patient->id)->latest('id')->get();
    }

    // The newest entry of each tooth is its current state
    #[Computed]
    public function states(): array
    {
        return $this->records->unique('tooth')->pluck('condition', 'tooth')->all();
    }

    public function open(int $tooth): void
    {
        $all = [11,12,13,14,15,16,17,18,21,22,23,24,25,26,27,28,31,32,33,34,35,36,37,38,41,42,43,44,45,46,47,48,
            51,52,53,54,55,61,62,63,64,65,71,72,73,74,75,81,82,83,84,85];
        abort_unless(in_array($tooth, $all, true), 422);

        $this->resetValidation();
        $this->tooth = $tooth;
        $this->condition = $this->states[$tooth] ?? 'healthy';
        $this->note = '';
    }

    public function closeTooth(): void
    {
        $this->tooth = null;
    }

    public function save(): void
    {
        abort_unless($this->canEdit() && $this->tooth, 403);
        $this->validate([
            'condition' => ['required', Rule::in(array_keys(ToothRecord::CONDITIONS))],
            'note' => 'nullable|string|max:1000',
        ]);

        if ($this->condition === ($this->states[$this->tooth] ?? 'healthy') && trim($this->note) === '') {
            $this->addError('note', 'Change the condition or write a note.');

            return;
        }

        ToothRecord::create([
            'patient_id' => $this->patient->id, 'dentist_id' => Auth::user()->dentist->id,
            'tooth' => $this->tooth, 'condition' => $this->condition, 'note' => trim($this->note) ?: null,
        ]);
        $this->note = '';
        unset($this->records, $this->states);
    }

    // Only the dentist who wrote an entry can remove it
    public function remove(int $id): void
    {
        abort_unless($this->canEdit(), 403);
        ToothRecord::where('patient_id', $this->patient->id)
            ->where('dentist_id', Auth::user()->dentist->id)->findOrFail($id)->delete();
        unset($this->records, $this->states);
        $this->condition = $this->states[$this->tooth] ?? 'healthy';
    }
};
?>

@php
    $labels = \App\Models\ToothRecord::CONDITIONS;
    // Root and crown outlines, roots pointing up
    $shapes = [
        'incisor' => ['M14 34 Q17 8 20 3 Q23 8 26 34Z', 'M11 34 H29 L31 62 Q20 66 9 62Z'],
        'canine' => ['M13 34 Q17 6 20 1 Q23 6 27 34Z', 'M11 34 H29 L30 55 L20 67 L10 55Z'],
        'premolar' => ['M12 34 Q14 10 17 5 L20 22 L23 5 Q26 10 28 34Z', 'M9 34 H31 Q35 56 27 63 L20 58 L13 63 Q5 56 9 34Z'],
        'molar' => ['M7 34 Q8 10 12 4 L17 26 L20 8 L23 26 L28 4 Q32 10 33 34Z', 'M5 34 H35 Q39 58 31 63 L25 58 L20 63 L15 58 L9 63 Q1 58 5 34Z'],
    ];
    $type = function (int $t) {
        $n = $t % 10;
        return $n <= 2 ? 'incisor' : ($n === 3 ? 'canine' : ($t < 50 && $n <= 5 ? 'premolar' : 'molar'));
    };
@endphp

<div x-data="{ set: @js($set) }">
    <x-ui.card class="mt-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <x-ui.card.title class="mb-0">Teeth</x-ui.card.title>
            <div class="flex gap-2">
                @foreach (['adult' => 'Adult', 'child' => 'Child'] as $key => $label)
                    <button type="button" x-on:click="set = '{{ $key }}'" :aria-pressed="set === '{{ $key }}'"
                            :class="set === '{{ $key }}' ? 'bg-brand-500 text-white' : 'text-gray-600 dark:text-gray-400'"
                            class="rounded-lg px-3 py-1.5 text-sm font-medium">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <div class="overflow-x-auto" dir="ltr">
            @foreach (['adult', 'child'] as $group)
                <div x-show="set === '{{ $group }}'" @if ($group !== $set) x-cloak @endif class="mx-auto w-max space-y-3">
                    @foreach ($this->rows($group) as $i => $row)
                        <div class="flex justify-center gap-1">
                            @foreach ($row as $n)
                                @php
                                    $state = $this->states[$n] ?? 'healthy';
                                    [$root, $crown] = $shapes[$type($n)];
                                @endphp
                                <button type="button" wire:key="tooth-{{ $n }}-{{ $state }}" wire:click="open({{ $n }})"
                                        title="Tooth {{ $n }}: {{ $labels[$state] }}" aria-label="Tooth {{ $n }}: {{ $labels[$state] }}"
                                        class="flex flex-col items-center rounded-lg p-0.5 hover:bg-brand-500/10 {{ $loop->iteration === count($row) / 2 ? 'me-3' : '' }}">
                                    <svg viewBox="0 0 40 70" class="h-16 w-9" aria-hidden="true">
                                        <g @if ($i === 1) transform="translate(0 70) scale(1 -1)" @endif stroke="#98a2b3" stroke-width="1.5" stroke-linejoin="round">
                                            @if ($state === 'missing')
                                                <path d="{{ $root }}" fill="none" stroke-dasharray="3 3" opacity=".5"/>
                                                <path d="{{ $crown }}" fill="none" stroke-dasharray="3 3" opacity=".5"/>
                                                <path d="M10 26 L30 48 M30 26 L10 48" stroke="#f04438" stroke-width="3"/>
                                            @else
                                                @if ($state === 'implant')
                                                    <path d="M16 34 L18 6 H22 L24 34Z" fill="#667085"/>
                                                    <path d="M13 12 H27 M13 19 H27 M13 26 H27" stroke="#475467" stroke-width="2.5"/>
                                                @else
                                                    <path d="{{ $root }}" fill="#f5e6c8"/>
                                                @endif
                                                <path d="{{ $crown }}" fill="{{ $state === 'crown' ? '#f5b73d' : '#ffffff' }}"/>
                                                @if ($state === 'cavity') <circle cx="20" cy="48" r="7" fill="#4a2c17"/> @endif
                                                @if ($state === 'filled') <path d="M13 43 Q20 38 27 45 Q26 55 18 54 Q12 52 13 43Z" fill="#8c96a8"/> @endif
                                                @if ($state === 'root_canal') <path d="M20 48 L20 10 M20 48 L15 16 M20 48 L25 16" fill="none" stroke="#d6336c" stroke-width="2.5"/> @endif
                                                @if ($state === 'fractured') <path d="M23 34 L17 44 L24 50 L18 64" fill="none" stroke="#f04438" stroke-width="2.5"/> @endif
                                            @endif
                                        </g>
                                    </svg>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ $n }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>

        <p class="font-medium text-gray-800 dark:text-white/90">Tooth notes</p>
        <x-ui.table>
            <x-slot:head><th>Tooth</th><th>Condition</th><th>Note</th><th>Dentist</th><th>Date</th></x-slot:head>
            @forelse ($this->records as $r)
                <tr wire:key="row-{{ $r->id }}">
                    <td><button type="button" wire:click="open({{ $r->tooth }})" class="font-medium text-brand-500">{{ $r->tooth }}</button></td>
                    <td>{{ $labels[$r->condition] ?? $r->condition }}</td>
                    <td>{{ $r->note ?: '—' }}</td>
                    <td>{{ $r->dentist->name }}</td>
                    <td class="whitespace-nowrap">{{ $r->created_at->format('d M Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="5">No tooth notes yet.</td></tr>
            @endforelse
        </x-ui.table>

        @if ($tooth)
            <div class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4" wire:keydown.escape.window="closeTooth">
                <div role="dialog" aria-modal="true" aria-label="Tooth {{ $tooth }}" x-trap.noscroll="true"
                     class="max-h-full w-full max-w-lg space-y-4 overflow-y-auto rounded-2xl bg-white p-6 text-sm text-gray-700 shadow-2xl dark:bg-gray-800 dark:text-gray-300">
                    <div class="flex justify-between">
                        <h3 class="text-lg font-semibold text-gray-800 dark:text-white/90">Tooth {{ $tooth }} · {{ $labels[$this->states[$tooth] ?? 'healthy'] }}</h3>
                        <button type="button" wire:click="closeTooth" class="text-brand-500">Close</button>
                    </div>

                    @if ($this->canEdit())
                        <form wire:submit="save" class="space-y-3">
                            <x-ui.native-select wire:model="condition" aria-label="Condition">
                                @foreach ($labels as $value => $label) <option value="{{ $value }}">{{ $label }}</option> @endforeach
                            </x-ui.native-select>
                            <x-ui.textarea wire:model="note" maxlength="1000" placeholder="What happened? Notes…" aria-label="Note"></x-ui.textarea>
                            @error('note') <p class="text-red-500">{{ $message }}</p> @enderror
                            <x-ui.button type="submit" wire:loading.attr="disabled">Save</x-ui.button>
                        </form>
                    @endif

                    <div class="space-y-2">
                        <p class="font-medium">History</p>
                        @forelse ($this->records->where('tooth', $tooth) as $record)
                            <div wire:key="record-{{ $record->id }}" class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                                <p class="font-medium">{{ $labels[$record->condition] ?? $record->condition }}</p>
                                @if ($record->note) <p>{{ $record->note }}</p> @endif
                                <p class="text-xs text-gray-500">{{ $record->dentist->name }} · {{ $record->created_at->format('d M Y H:i') }}</p>
                                @if ($this->canEdit() && $record->dentist_id === auth()->user()->dentist->id)
                                    <button type="button" wire:click="remove({{ $record->id }})" wire:confirm="Remove this entry?" class="text-xs text-red-500">Remove</button>
                                @endif
                            </div>
                        @empty
                            <p class="text-gray-500">Nothing recorded for this tooth.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        @endif
    </x-ui.card>
</div>

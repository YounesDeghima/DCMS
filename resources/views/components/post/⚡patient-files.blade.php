<?php

use App\Models\Patient;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    #[Locked]
    public Patient $patient;
    public $file = null;
    public string $popup = '';

    public function boot(): void
    {
        abort_unless(in_array(Auth::user()?->role, ['admin', 'dentist'], true), 403);
    }

    public function saveFile(): void
    {
        $this->validate(['file' => 'required|file|mimes:jpg,jpeg,png,pdf|max:10240']);
        $this->patient->files()->create([
            'name' => Str::limit($this->file->getClientOriginalName(), 200, ''),
            'path' => $this->file->store('patients/'.$this->patient->id, 'local'),
            'uploaded_by' => Auth::id(),
        ]);
        $this->reset('file');
    }
};
?>

@php($open = $popup ? $patient->files()->find((int) $popup) : null)

<x-ui.card class="text-sm text-gray-700 dark:text-gray-300">
    <form wire:submit="saveFile" class="flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-gray-300 p-4 dark:border-gray-700">
        <p class="w-full font-medium">Add a photo, X-ray or PDF (up to 10 MB)</p>
        <p wire:loading wire:target="file" class="w-full">Uploading…</p>
        <x-ui.file-input wire:model="file" accept=".jpg,.jpeg,.png,.pdf" aria-label="File" class="max-w-sm" />
        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="file,saveFile">Upload</x-ui.button>
        @error('file') <p class="text-red-500">{{ $message }}</p> @enderror
    </form>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @forelse ($patient->files()->latest('id')->get() as $f)
            <button type="button" wire:key="f-{{ $f->id }}" wire:click="$set('popup', '{{ $f->id }}')" class="rounded-lg border border-gray-200 p-2 text-start dark:border-gray-700">
                @if (preg_match('/\.(jpe?g|png)$/i', $f->name))
                    <img src="{{ route('files.view', $f) }}" alt="{{ $f->name }}" loading="lazy" class="h-28 w-full rounded object-cover">
                @else
                    <span class="flex h-28 items-center justify-center text-xl font-semibold">PDF</span>
                @endif
                <span class="block truncate">{{ $f->name }}</span>
                <span class="text-xs text-gray-500">{{ $f->created_at?->format('d M Y') }}</span>
            </button>
        @empty
            <p>No files yet.</p>
        @endforelse
    </div>

    @if ($open)
        <x-clinic.modal :title="$open->name" wide>
            @php($ids = $patient->files()->latest('id')->pluck('id'))
            @php($at = $ids->search($open->id))
            <div class="flex justify-between">
                <button type="button" @disabled($at === 0) wire:click="$set('popup', '{{ $ids->get($at - 1) }}')" class="text-brand-500 disabled:opacity-40">Previous</button>
                <span>{{ $at + 1 }} of {{ $ids->count() }}</span>
                <button type="button" @disabled($at === $ids->count() - 1) wire:click="$set('popup', '{{ $ids->get($at + 1) }}')" class="text-brand-500 disabled:opacity-40">Next</button>
            </div>
            @if (preg_match('/\.(jpe?g|png)$/i', $open->name))
                <img src="{{ route('files.view', $open) }}" alt="{{ $open->name }}" class="mx-auto max-h-[65vh] rounded object-contain">
            @else
                <iframe src="{{ route('files.view', $open) }}" title="{{ $open->name }}" class="h-[60vh] w-full"></iframe>
            @endif
            <a href="{{ route('files.download', $open) }}" class="text-brand-500">Download</a>
        </x-clinic.modal>
    @endif
</x-ui.card>

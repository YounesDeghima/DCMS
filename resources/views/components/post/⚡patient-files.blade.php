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

@php($files = $patient->files()->latest('id')->get())

<div x-data="{ open: null }" x-on:keydown.escape.window="open = null">

    <x-ui.card class="text-sm text-gray-700 dark:text-gray-300">
        <form wire:submit="saveFile" class="flex flex-wrap items-center gap-3 rounded-lg border border-dashed border-gray-300 p-4 dark:border-gray-700">
            <p class="w-full font-medium">Add a photo, X-ray or PDF (up to 10 MB)</p>
            <p wire:loading wire:target="file" class="w-full">Uploading…</p>
            <x-ui.file-input wire:model="file" accept=".jpg,.jpeg,.png,.pdf" aria-label="File" class="max-w-sm" />
            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="file,saveFile">Upload</x-ui.button>
            @error('file') <p class="text-red-500">{{ $message }}</p> @enderror
        </form>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @forelse ($files as $f)
                <button type="button" wire:key="f-{{ $f->id }}" x-on:click="open = {{ $f->id }}" class="rounded-lg border border-gray-200 p-2 text-start dark:border-gray-700">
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

        @foreach ($files as $i => $f)
            <template x-if="open === {{ $f->id }}" wire:key="view-{{ $f->id }}-{{ $files->count() }}">
                <div class="fixed inset-0 z-[999999] flex items-center justify-center bg-black/50 p-4" x-on:click.self="open = null">
                    <div role="dialog" aria-modal="true" aria-label="{{ $f->name }}" x-trap.noscroll="true"
                         class="max-h-full w-full max-w-3xl space-y-3 overflow-y-auto rounded-2xl bg-white p-6 dark:bg-gray-800">
                        <div class="flex justify-between gap-3">
                            <h3 class="truncate text-lg font-semibold">{{ $f->name }}</h3>
                            <button type="button" x-on:click="open = null" class="text-brand-500">Close</button>
                        </div>
                        <div class="flex justify-between">
                            <button type="button" @disabled($i === 0) x-on:click="open = {{ $files[$i - 1]->id ?? 'null' }}" class="text-brand-500 disabled:opacity-40">Previous</button>
                            <span>{{ $i + 1 }} of {{ $files->count() }}</span>
                            <button type="button" @disabled($i === $files->count() - 1) x-on:click="open = {{ $files[$i + 1]->id ?? 'null' }}" class="text-brand-500 disabled:opacity-40">Next</button>
                        </div>
                        @if (preg_match('/\.(jpe?g|png)$/i', $f->name))
                            <img src="{{ route('files.view', $f) }}" alt="{{ $f->name }}" class="mx-auto max-h-[65vh] rounded object-contain">
                        @else
                            <iframe src="{{ route('files.view', $f) }}" title="{{ $f->name }}" class="h-[60vh] w-full"></iframe>
                        @endif
                        <a href="{{ route('files.download', $f) }}" class="text-brand-500">Download</a>
                    </div>
                </div>
            </template>
        @endforeach
    </x-ui.card>
</div>

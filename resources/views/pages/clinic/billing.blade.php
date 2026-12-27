@extends('layouts.app')

@section('content')
    <div x-data="{ tab: 'ready' }" class="space-y-4 text-sm text-gray-600 dark:text-gray-400">
        <div class="rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3">
            <h1 class="text-xl font-semibold text-gray-800 dark:text-white/90">Billing</h1>
            <p>Create invoices and record payments</p>

            <div class="mt-4 flex flex-wrap gap-2">
                @foreach (['ready' => 'Ready to bill', 'invoices' => 'Invoices'] as $key => $label)
                    <button type="button" @click="tab = '{{ $key }}'"
                            :class="tab === '{{ $key }}' ? 'bg-brand-500 text-white' : 'hover:bg-gray-100 dark:hover:bg-white/5'"
                            class="rounded-lg px-3 py-2 font-medium">{{ $label }}</button>
                @endforeach
            </div>
        </div>

        <section x-show="tab === 'ready'">
            <livewire:post.ready-to-bill />
        </section>

        <section x-show="tab === 'invoices'" x-cloak>
            <livewire:post.invoices-table />
        </section>
    </div>
@endsection

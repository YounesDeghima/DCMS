@extends('layouts.fullscreen-layout')

@section('content')
    <div class="min-h-screen bg-gray-50 dark:bg-gray-900">
        {{-- Header --}}
        <header class="sticky top-0 z-50 border-b border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <a href="{{ route('home') }}" class="text-xl font-semibold text-gray-800 dark:text-white/90">
                    {{ config('app.name') }}
                </a>

                <nav class="hidden items-center gap-6 text-sm text-gray-600 md:flex dark:text-gray-400">
                    <a href="#book" class="hover:text-brand-500">Book</a>
                    <a href="#services" class="hover:text-brand-500">Services</a>
                    <a href="#dentists" class="hover:text-brand-500">Dentists</a>
                    <a href="#hours" class="hover:text-brand-500">Opening hours</a>
                </nav>

                <div class="flex items-center gap-2">
                    <x-ui.button variant="outline" size="icon-sm" aria-label="Toggle dark mode" x-on:click="$store.theme.toggle()">
                        <x-svg.moon class="dark:hidden" />
                        <x-svg.sun class="hidden dark:block" />
                    </x-ui.button>

                    @auth
                        <x-ui.button as="a" size="sm" href="{{ route(auth()->user()->homeRoute()) }}">My account</x-ui.button>
                    @else
                        <x-ui.button as="a" variant="outline" size="sm" href="{{ route('signin') }}">Sign in</x-ui.button>
                        <x-ui.button as="a" size="sm" class="hidden sm:inline-flex" href="{{ route('signup') }}">Sign up</x-ui.button>
                    @endauth
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 sm:px-6">
            {{-- Hero --}}
            <section class="py-16 text-center sm:py-24">
                <x-ui.badge size="lg">Dental clinic</x-ui.badge>

                <h1 class="text-title-md sm:text-title-xl mx-auto mt-5 max-w-3xl font-semibold text-gray-800 dark:text-white/90">
                    Healthy smiles start here
                </h1>

                <p class="mx-auto mt-4 max-w-xl text-gray-500 dark:text-gray-400">
                    See our services, meet our dentists and check when we are open.
                </p>

                <div class="mt-8 flex flex-wrap justify-center gap-3">
                    <x-ui.button as="a" size="lg" href="#book">Book appointment</x-ui.button>
                    <x-ui.button as="a" variant="outline" size="lg" href="#services">View services</x-ui.button>
                </div>
            </section>

            {{-- Booking --}}
            <section id="book" class="scroll-mt-20 py-10">
                <h2 class="text-heading-six mb-6 font-semibold text-gray-800 dark:text-white/90">Book an appointment</h2>

                <x-ui.card class="max-w-2xl">
                    @if (session('booked'))
                        <p role="status" class="text-sm font-medium text-green-600">{{ session('booked') }}</p>
                    @endif
                    <x-clinic.flash />

                    <form method="POST" action="{{ route('book') }}" class="grid gap-4 sm:grid-cols-2">
                        @csrf
                        <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
                        <x-clinic.field label="First name"><x-ui.input name="first_name" value="{{ old('first_name') }}" autocomplete="given-name" required /></x-clinic.field>
                        <x-clinic.field label="Last name"><x-ui.input name="last_name" value="{{ old('last_name') }}" autocomplete="family-name" required /></x-clinic.field>
                        <x-clinic.field label="Phone number"><x-ui.input type="tel" name="phone_number" value="{{ old('phone_number') }}" placeholder="0555 00 00 00" required /></x-clinic.field>
                        <x-clinic.field label="Preferred day"><x-ui.input type="date" name="preferred_date" value="{{ old('preferred_date') }}" min="{{ today()->addDay()->toDateString() }}" max="{{ today()->addDays(config('clinic.booking_days_ahead'))->toDateString() }}" required /></x-clinic.field>
                        <x-clinic.field label="Service">
                            <x-ui.native-select name="service_id" required>
                                @foreach ($services as $service) <option value="{{ $service->id }}" @selected(old('service_id') == $service->id)>{{ $service->name }}</option> @endforeach
                            </x-ui.native-select>
                        </x-clinic.field>
                        <x-clinic.field label="Dentist">
                            <x-ui.native-select name="requested_dentist_id">
                                <option value="">First available</option>
                                @foreach ($dentists as $dentist)
                                    <option value="{{ $dentist->id }}" @selected(old('requested_dentist_id') == $dentist->id)>{{ $dentist->name }}@if ($freeDays[$dentist->id]) (from {{ $freeDays[$dentist->id]->format('d M') }}) @endif</option>
                                @endforeach
                            </x-ui.native-select>
                        </x-clinic.field>
                        <x-clinic.field label="Anything we should know? (optional)" class="sm:col-span-2"><x-ui.textarea name="notes" maxlength="500">{{ old('notes') }}</x-ui.textarea></x-clinic.field>
                        <x-ui.button type="submit" size="lg" class="sm:col-span-2">Send request</x-ui.button>
                    </form>
                </x-ui.card>
            </section>

            {{-- Services --}}
            <section id="services" class="scroll-mt-20 py-10">
                <h2 class="text-heading-six mb-6 font-semibold text-gray-800 dark:text-white/90">Our services</h2>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @forelse ($services as $service)
                        <x-ui.card>
                            <x-ui.card.title class="mb-0">{{ $service->name }}</x-ui.card.title>
                            <p class="flex-1 text-sm text-gray-500 dark:text-gray-400">{{ $service->description }}</p>
                            <div class="flex items-center justify-between">
                                <x-ui.badge color="gray">{{ $service->duration }} min</x-ui.badge>
                                <span class="font-semibold text-gray-800 dark:text-white/90">{{ number_format($service->price) }} DA</span>
                            </div>
                        </x-ui.card>
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">Our service list is coming soon.</p>
                    @endforelse
                </div>
            </section>

            {{-- Dentists --}}
            <section id="dentists" class="scroll-mt-20 py-10">
                <h2 class="text-heading-six mb-6 font-semibold text-gray-800 dark:text-white/90">Our dentists</h2>

                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @forelse ($dentists as $dentist)
                        <x-ui.card class="flex-row items-center gap-4">
                            <x-ui.avatar size="xl">
                                <x-ui.avatar.image src="{{ $dentist->user->avatar_url }}" alt="" />
                                <x-ui.avatar.fallback>{{ mb_substr($dentist->user->first_name, 0, 1) }}{{ mb_substr($dentist->user->last_name, 0, 1) }}</x-ui.avatar.fallback>
                            </x-ui.avatar>
                            <div>
                                <p class="font-medium text-gray-800 dark:text-white/90">
                                    Dr. {{ $dentist->user->first_name }} {{ $dentist->user->last_name }}
                                </p>
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ str_replace('_', ' ', $dentist->specialty) }}</p>
                                @if ($freeDays[$dentist->id]) <p class="text-sm text-brand-500">Free from {{ $freeDays[$dentist->id]->format('D d M') }}</p> @endif
                            </div>
                        </x-ui.card>
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">Our team will be listed here soon.</p>
                    @endforelse
                </div>
            </section>

            {{-- Opening hours --}}
            <section id="hours" class="scroll-mt-20 py-10">
                <h2 class="text-heading-six mb-6 font-semibold text-gray-800 dark:text-white/90">Opening hours</h2>

                <x-ui.card class="max-w-xl gap-0">
                    @foreach ($hours as $day => $slots)
                        <div class="flex items-center justify-between gap-4 border-b border-gray-100 py-3 text-sm last:border-0 dark:border-gray-800">
                            <span class="font-medium text-gray-700 dark:text-gray-300">{{ $day }}</span>
                            @if ($slots)
                                <span class="text-gray-500 dark:text-gray-400" dir="ltr">
                                    {{ collect($slots)->map(fn ($slot) => $slot[0].' - '.$slot[1])->join(', ') }}
                                </span>
                            @else
                                <x-ui.badge color="error" size="sm">Closed</x-ui.badge>
                            @endif
                        </div>
                    @endforeach
                </x-ui.card>
            </section>
        </main>

        <footer class="mt-10 border-t border-gray-200 py-6 text-center text-sm text-gray-500 dark:border-gray-800 dark:text-gray-400">
            &copy; {{ date('Y') }} {{ config('app.name') }}
        </footer>
    </div>
@endsection

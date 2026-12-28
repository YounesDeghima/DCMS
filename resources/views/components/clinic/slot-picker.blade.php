{{--
    Day + time picker. Reads the dentist and service from the surrounding form.
    Unavailable times are greyed out. Sends either one "name" field (date and time together)
    or two fields, "dateName" and "timeName".
--}}
@props(['dentistField', 'serviceId' => null, 'name' => null, 'dateName' => null, 'timeName' => null, 'date' => null, 'time' => null, 'min' => null, 'ignore' => null, 'required' => true])
<div {{ $attributes->class('flex flex-col gap-2') }}
    x-data="{
        date: @js($date ?? ''), time: @js($time ?? ''), slots: [], info: '', state: 'idle', request: 0, error: '',
        async load() {
            const form = this.$root.closest('form');
            const box = this.$root.closest('details');
            if (box && ! box.open) return;
            const service = @js($serviceId) ?? form.elements['service_id']?.value;
            if (! this.date || ! service) { this.slots = []; this.state = 'idle'; return; }
            const id = ++this.request;
            this.state = 'loading';
            const query = new URLSearchParams({ date: this.date, service_id: service, dentist_id: form.elements[@js($dentistField)].value });
            if (@js($ignore)) query.set('ignore', @js($ignore));
            try {
                const response = await fetch(@js(route('slots', [], false)) + '?' + query, { headers: { Accept: 'application/json' } });
                if (! response.ok) throw new Error(response.status);
                const { slots, hours, minutes } = await response.json();
                if (id !== this.request) return;
                this.info = [hours, 'Visit length: ' + minutes + ' min'].filter(Boolean).join(' · ');
                this.slots = slots;
                this.state = 'ready';
                if (! slots.some(s => s.free && s.time === this.time)) this.time = '';
            } catch (e) {
                if (id === this.request) { this.slots = []; this.state = 'error'; this.error = e.message; }
            }
        },
    }"
    x-init="load(); $root.closest('details')?.addEventListener('toggle', () => load()); $root.closest('form').addEventListener('change', e => { if (['service_id', @js($dentistField)].includes(e.target.name)) load() })">
    <x-clinic.field label="Day">
        <x-ui.input type="date" :name="$dateName" x-model="date" x-on:change="load()" min="{{ $min ?? today()->toDateString() }}" max="{{ today()->addDays(config('clinic.booking_days_ahead'))->toDateString() }}" :required="$required" />
    </x-clinic.field>

    <p class="text-sm font-medium text-gray-700 dark:text-gray-300">Time</p>
    <p class="text-sm text-gray-500" x-show="state === 'idle'">Choose a day to see the times.</p>
    <p class="text-sm text-gray-500" x-show="state === 'loading'" x-cloak>Loading…</p>
    <p class="text-sm text-red-500" x-show="state === 'error'" x-cloak x-text="error === '429' ? 'Too many requests. Wait a minute, then pick the day again.' : 'Could not load the times (error ' + error + '). Pick the day again.'"></p>
    <p class="text-sm text-gray-500" x-show="state === 'ready' && ! slots.some(s => s.free)" x-cloak>No free time on this day. Try another day or dentist.</p>

    <p class="text-sm text-gray-700 dark:text-gray-300" x-show="state === 'ready'" x-cloak x-text="info"></p>

    <div class="grid grid-cols-3 gap-2 sm:grid-cols-5" x-show="state === 'ready'" x-cloak dir="ltr">
        <template x-for="slot in slots" :key="slot.time">
            <button type="button" :disabled="! slot.free" :aria-pressed="time === slot.time" x-on:click="time = slot.time" x-text="slot.time"
                :title="{ booked: 'Already booked', short: 'The visit would not fit before the shift ends', off: 'Not working', past: 'Time has passed' }[slot.reason] || 'Free'"
                class="h-10 rounded-lg border text-sm"
                :class="! slot.free ? 'cursor-not-allowed border-gray-200 bg-gray-100 text-gray-400 line-through dark:border-gray-800 dark:bg-gray-800 dark:text-gray-600'
                    : (time === slot.time ? 'border-brand-500 bg-brand-500 text-white' : 'border-gray-300 text-gray-800 hover:border-brand-500 dark:border-gray-700 dark:text-white/90')"></button>
        </template>
    </div>
    <p class="text-xs text-gray-500" x-show="state === 'ready' && slots.some(s => s.reason === 'booked')" x-cloak>
        Booked: <span x-text="slots.filter(s => s.reason === 'booked').map(s => s.time).join(', ')"></span>. Other greyed times are outside working hours or too close to the end of a shift.
    </p>

    @if ($name)
        <input type="hidden" name="{{ $name }}" :value="date && time ? date + 'T' + time : ''">
    @else
        <input type="hidden" name="{{ $timeName }}" :value="time">
    @endif
</div>

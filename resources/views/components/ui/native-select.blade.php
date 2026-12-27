{{-- Plain <select> styled like x-ui.input, for normal form posts. --}}
@use('App\Support\TwMerge')
<select {{ $attributes->except('class') }} class="{{ TwMerge::merge('h-11 w-full rounded-[10px] border border-gray-300 bg-white px-3 text-sm text-gray-800 shadow-theme-xs outline-hidden focus:border-brand-300 focus:ring-3 focus:ring-brand-500/20 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90', $attributes->get('class')) }}">{{ $slot }}</select>

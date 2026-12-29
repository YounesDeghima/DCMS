{{-- Simple scrollable table. Slots: head (th cells) and the body rows. --}}
@props(['head'])
<div class="overflow-x-auto">
    <table class="w-full text-start text-sm text-gray-700 dark:text-gray-300 [&_td]:px-3 [&_td]:py-3 [&_th]:px-3 [&_th]:py-2 [&_th]:text-start [&_th]:font-medium [&_th]:text-gray-500 [&_tbody_tr]:border-t [&_tbody_tr]:border-gray-100 dark:[&_tbody_tr]:border-gray-800">
        <thead><tr>{{ $head }}</tr></thead>
        <tbody>{{ $slot }}</tbody>
    </table>
</div>

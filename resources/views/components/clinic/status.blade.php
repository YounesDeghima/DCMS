@props(['status'])
<x-ui.badge size="sm" color="{{ config('clinic.statuses.'.$status, 'gray') }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</x-ui.badge>

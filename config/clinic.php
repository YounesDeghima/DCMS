<?php

// Clinic settings. Change these here; no code changes needed.
return [
    'currency' => 'DA',
    'open_days' => ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday'],
    'booking_days_ahead' => 60,
    'slot_minutes' => 15,
    'statuses' => [ // badge colors
        'pending' => 'warning', 'confirmed' => 'primary', 'checked_in' => 'info', 'completed' => 'success',
        'cancelled' => 'gray', 'no_show' => 'error', 'rejected' => 'error', 'approved' => 'success',
        'in_progress' => 'info', 'done' => 'success', 'unpaid' => 'error', 'partial' => 'warning',
        'paid' => 'success', 'void' => 'gray',
    ],
];

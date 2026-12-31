<?php

// Clinic settings. Change these here; no code changes needed.
return [
    'name' => 'YM Dental Clinic',
    'address' => 'Your Moms House',
    'phone' => 'Your Moms Phone Number',
    'currency' => 'DA',
    'specialties' => ['General_dentistry', 'Orthodontics', 'Endodontics', 'Periodontics', 'Prosthodontics',
        'Oral and maxillofacial surgery', 'Pediatric dentistry', 'Oral medicine and pathology', 'Oral radiology'],
    'open_days' => ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'],
    'booking_days_ahead' => 60,
    'slot_minutes' => 15,
    'picker_step_minutes' => 30, // gap between the times shown in the picker
    'statuses' => [ // badge colors
        'pending' => 'warning', 'confirmed' => 'primary', 'checked_in' => 'info', 'completed' => 'success',
        'cancelled' => 'gray', 'no_show' => 'error', 'rejected' => 'error', 'approved' => 'success',
        'in_progress' => 'info', 'done' => 'success', 'unpaid' => 'error', 'partial' => 'warning',
        'paid' => 'success', 'void' => 'gray',

    ],
];

<?php

return [
    'defaultDangerActions' => [
        [
            'id' => 'logout',
            'title' => 'Logout',
            'description' => 'Sign out',
            'buttonText' => 'Logout',
            'variant' => 'outline',
            'icon' => 'log-out',
            'iconClass' => 'size-5 rtl:rotate-180',
            'route' => 'logout',
            'method' => 'POST',
            'for'=>'logout',
        ],
        [
            'id' => 'delete-account',
            'title' => 'Delete account',
            'description' => 'Permanently remove your account and all data.',
            'buttonText' => 'Delete',
            'variant' => 'danger-outline',
            'icon' => 'trash-bin',
            'iconClass' => 'size-5',
            'route' => 'account.delete',
            'method'=>'POST',
            'for'=>'delete_account',
        ],
    ],
];

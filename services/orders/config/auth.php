<?php

return [
    'defaults' => [
        'guard' => env('AUTH_GUARD'),
        'passwords' => env('AUTH_PASSWORD_BROKER'),
    ],

    // Clear the local authentication entries inherited from Laravel.
    'guards' => ['web' => null],
    'providers' => ['users' => null],
    'passwords' => ['users' => null],
];

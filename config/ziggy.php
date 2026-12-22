<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Ziggy Route Groups
    |--------------------------------------------------------------------------
    |
    | Restrict internal admin and sanctum endpoints from being serialized
    | into unauthenticated guest HTML responses.
    |
    */

    'groups' => [
        'public' => [
            '!admin.*',
            '!sanctum.*',
        ],
    ],
];

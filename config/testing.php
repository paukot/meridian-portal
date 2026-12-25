<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Testing Control API Secret
    |--------------------------------------------------------------------------
    |
    | Shared secret for the /api/testing endpoints, which exist only when
    | APP_ENV is "testing".
    |
    */

    'secret' => env('TESTING_SECRET'),

];

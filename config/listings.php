<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Parcels offered for sale
    |--------------------------------------------------------------------------
    |
    | Off until the real-estate advertising licences are issued. While off, the
    | portal shows "coming soon" in its place and the mobile API answers 404;
    | the listings already on record are kept and return when it is turned on.
    |
    */

    'enabled' => (bool) env('LISTINGS_ENABLED', false),

];

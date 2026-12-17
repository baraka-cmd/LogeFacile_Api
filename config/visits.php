<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Visit response policy
    |--------------------------------------------------------------------------
    | Keep null until the platform owner explicitly chooses the response SLA.
    | Set VISITS_PENDING_RESPONSE_HOURS in the deployment environment to enable
    | automatic expiration. A pending request is the only state eligible.
    */
    'pending_response_hours' => env('VISITS_PENDING_RESPONSE_HOURS') !== null
        ? max(1, (int) env('VISITS_PENDING_RESPONSE_HOURS'))
        : null,

    'slot_duration_minutes' => max(1, (int) env('VISITS_SLOT_DURATION_MINUTES', 60)),
];

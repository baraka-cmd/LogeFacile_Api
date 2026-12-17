<?php

return [
    'expiration' => [
        // Owner has two days to answer a newly submitted request.
        'owner_response_hours' => max(1, (int) env('VISIT_OWNER_RESPONSE_HOURS', 48)),

        // A participant has one day to answer a proposed appointment.
        'proposal_response_hours' => max(1, (int) env('VISIT_PROPOSAL_RESPONSE_HOURS', 24)),
    ],
];

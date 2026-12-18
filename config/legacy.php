<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Héritage commercial SHOPPRO
    |--------------------------------------------------------------------------
    |
    | LogeFacile n'expose pas les commandes, paiements, stocks, promotions,
    | boutiques ou parcours vendeur hérités de SHOPPRO. Ce drapeau reste
    | désactivé par défaut et ne doit être activé que pour une migration
    | temporaire et explicitement autorisée.
    |
    */
    'commerce_enabled' => (bool) env('LOGEFACILE_LEGACY_COMMERCE_ENABLED', false),
];

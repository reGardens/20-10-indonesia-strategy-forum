<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Survei Tokoh Politik ISF — Paywall Feature Flag
    |--------------------------------------------------------------------------
    | Default true untuk mengaktifkan gerbang tampilan Member Berbayar vs
    | Member Gratis sesuai mockup Survei Tokoh Politik ISF.
    | Dapat juga dioverride dari CMS (isf_settings key: survei_tokoh_config).
    */
    'tokoh_survey' => [
        'paywall_enabled' => (bool) env('ISF_TOKOH_SURVEY_PAYWALL_ENABLED', true),
        'default_min_respondents_threshold' => (int) env('ISF_TOKOH_SURVEY_MIN_THRESHOLD', 0),
    ],
];

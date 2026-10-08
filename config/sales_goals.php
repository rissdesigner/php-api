<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Sales goal metric defaults
    |--------------------------------------------------------------------------
    |
    | Values the frontend uses to prefill a new goal (GET /sales-goal-metrics).
    | Each goal stores its own target and weight, so changing these only affects
    | goals created afterwards. Default weights must add up to 100.
    | The counting rules of each metric live in App\Enums\SalesMetric.
    |
    */

    'metrics' => [
        'contacts' => ['default_target' => 10, 'default_weight' => 10],
        'events' => ['default_target' => 20, 'default_weight' => 10],
        'opportunities' => ['default_target' => 10, 'default_weight' => 15],
        'quotes' => ['default_target' => 8, 'default_weight' => 15],
        'paid_invoices' => ['default_target' => 100000, 'default_weight' => 50],
    ],

];

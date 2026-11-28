<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Facility & Capacity Constants
    |--------------------------------------------------------------------------
    */
    'facility_area_sqm' => 200,
    'total_tray_capacity' => 1600,

    /*
    |--------------------------------------------------------------------------
    | Target Climate Parameters
    |--------------------------------------------------------------------------
    */
    'climate' => [
        'temp_min' => 25.0,
        'temp_max' => 28.0,
        'humidity_min' => 55.0,
        'humidity_max' => 65.0,
        'rolling_days' => 3,
    ],

    /*
    |--------------------------------------------------------------------------
    | Unit Conversion Rules (Deterministic PHP)
    |--------------------------------------------------------------------------
    */
    'units' => [
        'bran_bag_kg' => 50,
        'carrot_barrel_kg' => 40,
    ],

    /*
    |--------------------------------------------------------------------------
    | Inventory & FCR Thresholds
    |--------------------------------------------------------------------------
    */
    'inventory' => [
        'bran_warning_runway_days' => 7,
        'actual_avg_lookback_days' => 14,
        'min_actual_days_for_avg' => 3,
    ],
    'fcr' => [
        'target_min' => 1.8,
        'target_max' => 2.2,
    ],

    /*
    |--------------------------------------------------------------------------
    | Biological Feed Consumption Estimates (kg per active tray per day)
    | Used automatically when daily reports do not log explicit feed weights.
    |--------------------------------------------------------------------------
    */
    'feed_estimates' => [
        'bran_kg_per_tray_day' => [
            'egg_micro' => 0.030,
            'larvae' => 0.085,
            'beetle' => 0.070,
            'pupa' => 0.000,
        ],
        'carrot_kg_per_tray_day' => [
            'egg_micro' => 0.005,
            'larvae' => 0.060,
            'beetle' => 0.045,
            'pupa' => 0.000,
        ],
        'carrot_pulp_kg_per_tray_day' => [
            'egg_micro' => 0.005,
            'larvae' => 0.075,
            'beetle' => 0.055,
            'pupa' => 0.000,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Biological Lifecycle & Breeder Fleet Rules (40x60 cm Boxes)
    |--------------------------------------------------------------------------
    */
    'breeding' => [
        'target_breeder_boxes' => 50,
        'egg_harvest_interval_days' => 5,
        'breeder_box_grams_standard' => 300, // Cycles 1 to 8
        'breeder_box_grams_late' => 400,     // Cycles 9 to 11 after live/dead sorting
        'breeder_sort_after_cycle' => 8,     // Live/dead sorting & 400g consolidation
        'breeder_retire_after_cycle' => 11,  // Mandatory retirement/culling

        'pupa_grams_per_breeder_tray' => 350, // ~15% emergence/loss buffer for 300g tray
        'cycle8_box_retention_rate' => 0.75,  // ~25% box reduction due to 300g -> 400g consolidation

        'beetle_transfer_interval_days' => 10,
        'beetle_cull_warning_days' => 70,
        'egg_to_larvae_days' => 28,
        'larvae_sift_interval_days' => 21,
        'larvae_split_min_days' => 45,
        'larvae_split_max_days' => 48,
        'larvae_pupation_candidate_days' => 65,
        'larvae_harvest_min_days' => 75,
        'pupa_emergence_days' => 7,
        'pupa_overdue_days' => 14,
        'pupation_pipeline_lookahead_days' => 21,
    ],
];

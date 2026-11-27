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
    ],
    'fcr' => [
        'target_min' => 1.8,
        'target_max' => 2.2,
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

        'beetle_transfer_interval_days' => 10,
        'beetle_cull_warning_days' => 70,
        'egg_to_larvae_days' => 28,
        'larvae_sift_interval_days' => 21,
        'larvae_split_min_days' => 45,
        'larvae_split_max_days' => 48,
        'larvae_harvest_min_days' => 75,
        'pupa_emergence_days' => 7,
        'pupation_pipeline_lookahead_days' => 21,
    ],
];

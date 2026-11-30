<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Facility & Capacity Constants
    |--------------------------------------------------------------------------
    */
    'facility_area_sqm' => 200,
    'total_tray_capacity' => 1600, // Includes the 50 breeder mesh boxes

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
    | Unit Conversion Rules (Calibrated to DreamWorm Workshop)
    |--------------------------------------------------------------------------
    */
    'units' => [
        'bran_bag_kg' => 33.0,
        'carrot_pulp_barrel_kg' => 25.0,
        'carrot_crate_kg' => 32.5, // لاغه هویج ۲۵ تا ۴۰ کیلوگرم
        'starter_fresh_bran_per_tray_kg' => 1.0, // + 1 kg recycled bran from 1.5mm sifting
    ],

    /*
    |--------------------------------------------------------------------------
    | Inventory & FCR Thresholds
    |--------------------------------------------------------------------------
    */
    'inventory' => [
        'bran_warning_runway_days' => 10,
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
            'egg_micro' => 0.020,
            'larvae' => 0.045,
            'beetle' => 0.055,
            'pupa' => 0.000,
        ],
        'carrot_kg_per_tray_day' => [
            'egg_micro' => 0.005,
            'larvae' => 0.045,
            'beetle' => 0.040,
            'pupa' => 0.000,
        ],
        'carrot_pulp_kg_per_tray_day' => [
            'egg_micro' => 0.005,
            'larvae' => 0.060,
            'beetle' => 0.050,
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

        'pupa_grams_per_breeder_tray' => 350,
        'cycle8_box_retention_rate' => 0.75,

        'beetle_cull_warning_days' => 70,

        // DreamWorm 2-pass Sifting & Sizing Protocol
        'first_sift_split_min_days' => 45,     // First frass sift + 150g split (1 -> 3 trays)
        'first_sift_split_max_days' => 65,
        'larvae_pupation_candidate_days' => 75, // 3mm sieve starts harvesting quality pupae
        'harvest_sizing_min_days' => 80,        // Second sift & 3mm / 1.5mm / 1.7mm grading
        'harvest_sizing_max_days' => 100,
        'stalled_warning_days' => 100,          // Overdue cohorts needing audit

        'pupa_emergence_days' => 7,
        'pupa_overdue_days' => 14,
        'pupation_pipeline_lookahead_days' => 21,
    ],
];

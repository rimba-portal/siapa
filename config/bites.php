<?php

declare(strict_types=1);

return [
    'auth' => [
        'authentication' => [
            'providers' => ['ldap', 'local'],
        ],
        'security' => [
            'face_auth_timeout_minutes' => 10,
            'face_match_threshold' => 0.50,
            'face_descriptor_dimensions' => 128,
            'face_min_detection_score' => 0.80,
            'face_capture_consistency_threshold' => 0.35,
            'face_verification_max_attempts' => 5,
            'face_verification_decay_seconds' => 60,
        ],
        'roles' => [
            'team_planner' => 'team_planner',
            'admin' => 'admin',
        ],
    ],
];

<?php

return [
    'bubt_data_path' => env('CPSPT_BUBT_DATA_PATH'),
    'bubt_student_csv_path' => env('CPSPT_BUBT_STUDENT_CSV_PATH'),
    'bubt_student_department' => env('CPSPT_BUBT_STUDENT_DEPARTMENT'),
    'admin' => [
        'username' => env('CPSPT_ADMIN_USERNAME', 'admin'),
        'name' => env('CPSPT_ADMIN_NAME', 'System Administrator'),
        'email' => env('CPSPT_ADMIN_EMAIL', 'admin@example.test'),
        'password' => env('CPSPT_ADMIN_PASSWORD'),
    ],
];

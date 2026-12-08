<?php

return [
    'queue' => env('INVITATION_QUEUE', 'invitation-generation'),
    'job_timeout' => (int) env('INVITATION_JOB_TIMEOUT', 300),
    'font_path' => env('INVITATION_FONT_PATH', public_path('fonts/Vazirmatn-Regular.ttf')),
    'font_family' => env('INVITATION_FONT_FAMILY', 'Vazirmatn'),
    'max_template_size_kb' => (int) env('INVITATION_MAX_TEMPLATE_SIZE_KB', 25600),
];

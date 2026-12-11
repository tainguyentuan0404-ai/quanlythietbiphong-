<?php

return [
    'enabled' => filter_var(env('NOTICE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'due_soon_hours' => (int) env('NOTICE_DUE_SOON_HOURS', 24),
    'skip_pattern' => (string) env('NOTICE_SKIP_PATTERN', '/^dh(sv|gv)\d+@gmail\.com$/'),
];

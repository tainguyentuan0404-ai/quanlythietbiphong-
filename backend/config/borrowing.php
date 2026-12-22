<?php

return [
    'violation_limit' => (int) env('BORROW_VIOLATION_LIMIT', 3),
    'late_return_hours' => (int) env('BORROW_LATE_RETURN_HOURS', 24),
    'term_starts' => ['09-05', '03-01'],
];

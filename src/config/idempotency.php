<?php

return [
    'ttl_hours' => (int) env('IDEMPOTENCY_TTL_HOURS', 24),
    'retention_days' => (int) env('IDEMPOTENCY_RETENTION_DAYS', 30),
];

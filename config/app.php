<?php
return [
 'name'=>getenv('APP_NAME') ?: 'ZasainAja API',
 'env'=>getenv('APP_ENV') ?: 'production',
 'debug'=>filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL),
 'url'=>rtrim(getenv('APP_URL') ?: '', '/'),
 'timezone'=>getenv('APP_TIMEZONE') ?: 'Asia/Jakarta',
 'origins'=>array_filter(array_map('trim', explode(',', getenv('CORS_ALLOWED_ORIGINS') ?: ''))),
 'token_ttl_days'=>(int)(getenv('TOKEN_TTL_DAYS') ?: 30),
 'upload_max_mb'=>(int)(getenv('UPLOAD_MAX_MB') ?: 8),
];

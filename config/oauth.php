<?php
/**
 * Google OAuth client configuration.
 * Values come from .env (see config/env.php) — never hardcode secrets here.
 */
require_once __DIR__ . '/env.php';

define('GOOGLE_CLIENT_ID', env('GOOGLE_CLIENT_ID') ?: '');
define('GOOGLE_CLIENT_SECRET', env('GOOGLE_CLIENT_SECRET') ?: '');
define('GOOGLE_REDIRECT_URI', env('GOOGLE_REDIRECT_URI') ?: '');


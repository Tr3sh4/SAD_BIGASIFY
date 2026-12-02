<?php
require_once __DIR__ . '/env.php';

define('MAIL_HOST',            'smtp.gmail.com');
define('MAIL_PORT',            465);              // switched from 587 to 465 (SSL)
define('MAIL_USERNAME',        env('MAIL_USERNAME') ?: '');
define('MAIL_PASSWORD',        env('MAIL_PASSWORD') ?: '');
define('MAIL_FROM',            env('MAIL_FROM') ?: '');
define('MAIL_FROM_NAME',       'Bigasify Team');
define('MAIL_RESEND_COOLDOWN', 60);
define('MAIL_OTP_TTL',         300);
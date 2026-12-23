<?php
// Copy this file to config/config.php on the server and fill real values.
// config.php is gitignored and excluded from the zip. NEVER commit real secrets.
return [
    'db_host' => 'localhost',
    'db_name' => 'CHANGE_ME_database',
    'db_user' => 'CHANGE_ME_user',
    'db_pass' => 'CHANGE_ME_password',
    'install_key' => 'CHANGE_ME_long_random_install_key',
    'app_url' => 'https://hospital.morningit.org',
    // From address for password-reset email (PHP mail()). Use a mailbox on
    // your own domain created in hPanel -> Emails for best delivery.
    'mail_from' => 'no-reply@morningit.org',
    // Google OAuth (see README): redirect URI must be exactly
    // https://hospital.morningit.org/api/oauth.php?provider=google
    'google_client_id' => '',
    'google_client_secret' => '',
    // Facebook OAuth: redirect URI must be exactly
    // https://hospital.morningit.org/api/oauth.php?provider=facebook
    'facebook_app_id' => '',
    'facebook_app_secret' => '',
];

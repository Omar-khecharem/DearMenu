<?php
/**
 * Google OAuth Config
 * Remplace les valeurs ci-dessous par tes credentials Google Cloud Console
 */
return [
    'client_id'     => getenv('GOOGLE_CLIENT_ID') ?: '',
    'client_secret' => getenv('GOOGLE_CLIENT_SECRET') ?: '',
    'redirect_uri'  => getenv('GOOGLE_REDIRECT_URI') ?: 'https://dearmenu.com/api/auth/google/callback',
];

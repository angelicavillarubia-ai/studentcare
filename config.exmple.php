<?php
/**
 * Copy this file to config.local.php and fill in your own values.
 * config.local.php is listed in .gitignore - NEVER commit it.
 */
return [
    // --- Gmail (turn on 2-Step Verification, then create an App Password) ---
    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'encryption' => 'tls',                 // 'tls' (587), 'ssl' (465) or '' for none
    'auth'       => true,
    'username'   => 'yourname@gmail.com',
    'password'   => 'xxxx xxxx xxxx xxxx', // the 16-character App Password, NOT your Gmail password
    'from_email' => 'yourname@gmail.com',
    'from_name'  => 'Student Care',

    // --- Mailpit / MailHog (local inbox, if your lab network blocks email) ---
    // 'host' => 'localhost', 'port' => 1025, 'encryption' => '', 'auth' => false,
    // 'username' => '', 'password' => '',
    // 'from_email' => 'no-reply@studentcare.local', 'from_name' => 'Student Care',
];
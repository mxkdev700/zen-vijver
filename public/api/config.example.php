<?php

declare(strict_types=1);

/**
 * Copy this file to config.php on the server and fill in the mailbox passwords.
 * config.php must never be committed to git.
 */

if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    http_response_code(403);
    exit('Forbidden');
}

return [
    'smtp_host' => 'mail.zenvijver.nl',
    'smtp_port' => 587,

    'noreply_email' => 'noreply@zenvijver.nl',
    'noreply_password' => 'CHANGE_ME',
    'noreply_name' => 'Zen vijver',

    'info_email' => 'info@zenvijver.nl',
    'info_password' => 'CHANGE_ME',
    'info_name' => 'Zen vijver',

    'notify_to' => [
        'mxk700@gmail.com',
        'info@zenvijver.nl',
    ],
];

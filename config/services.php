<?php

return [
    'wolf-mail.mailer' => [
        'factory' => [\Wolf\Mail\BrevoMailer::class, 'fromSettings'],
    ],
];

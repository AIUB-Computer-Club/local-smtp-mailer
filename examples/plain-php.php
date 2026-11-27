<?php
/**
 * Example: Using LocalSmtpMailer in Custom / Plain PHP Projects
 */

require_once __DIR__ . '/../src/LocalSmtpMailer.php';
require_once __DIR__ . '/../src/helpers.php';

use AIUBCC\Mailer\LocalSmtpMailer;

// Example 1: Procedural drop-in replacement for native mail()
$sent = local_mail(
    'participant@example.com',
    'Registration Confirmation',
    'Hello! Thank you for registering for the contest.',
    ['Reply-To: support@yourdomain.com']
);

if ($sent) {
    echo "Email dispatched successfully via local_mail()!\n";
} else {
    echo "Failed to dispatch email.\n";
}

// Example 2: Object-Oriented usage with HTML & custom sender
$mailer = new LocalSmtpMailer('127.0.0.1', 25, 5, 'noreply@yourdomain.com', 'My Web App');

[$ok, $error] = $mailer->sendMail(
    'student@aiub.edu',
    'Your Event Pass & Credentials',
    '<h1>Welcome!</h1><p>Your event ticket has been verified.</p>',
    ['X-Application: EventSystem'],
    'noreply@yourdomain.com',
    'Event Team',
    true // isHtml
);

if ($ok) {
    echo "HTML Email dispatched successfully!\n";
} else {
    echo "Error sending email: " . $error . "\n";
}

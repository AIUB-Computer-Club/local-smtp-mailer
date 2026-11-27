<?php

use AIUBCC\Mailer\LocalSmtpMailer;

if (!function_exists('local_mail')) {
    /**
     * Drop-in alternative to native PHP mail() when mail() is disabled in php.ini.
     *
     * @param string|array $to
     * @param string $subject
     * @param string $message
     * @param array|string $additional_headers
     * @param string|null $from
     * @return bool
     */
    function local_mail($to, string $subject, string $message, $additional_headers = [], ?string $from = null): bool
    {
        $headersArray = [];
        if (is_string($additional_headers)) {
            $headersArray = preg_split("/\r\n|\n|\r/", trim($additional_headers));
        } elseif (is_array($additional_headers)) {
            $headersArray = $additional_headers;
        }

        $isHtml = false;
        foreach ($headersArray as $h) {
            if (stripos($h, 'Content-Type: text/html') !== false) {
                $isHtml = true;
                break;
            }
        }

        return LocalSmtpMailer::send($to, $subject, $message, $headersArray, $from, null, $isHtml);
    }
}

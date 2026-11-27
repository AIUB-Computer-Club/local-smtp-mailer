<?php

namespace AIUBCC\Mailer;

/**
 * LocalSmtpMailer
 *
 * Lightweight, zero-dependency PHP socket client to send mail directly
 * through local MTA (Exim, Postfix, Sendmail) on localhost (127.0.0.1:25).
 * 
 * Specifically designed for hardened cPanel, Linux, and cloud servers where
 * native PHP mail() is disabled via disable_functions in php.ini.
 *
 * @author AIUB Computer Club (ACC) Dev Team <accdevelopmentteam@gmail.com>
 * @license MIT
 */
class LocalSmtpMailer
{
    protected string $host;
    protected int $port;
    protected int $timeout;
    protected ?string $defaultFromEmail;
    protected ?string $defaultFromName;

    public function __construct(
        string $host = '127.0.0.1',
        int $port = 25,
        int $timeout = 5,
        ?string $defaultFromEmail = null,
        ?string $defaultFromName = null
    ) {
        $this->host = $host;
        $this->port = $port;
        $this->timeout = $timeout;
        $this->defaultFromEmail = $defaultFromEmail;
        $this->defaultFromName = $defaultFromName;
    }

    /**
     * Send an email using raw SMTP over localhost socket.
     *
     * @param string|array $to Recipient email address or ['email' => 'name']
     * @param string $subject Email subject line
     * @param string $body Email content (Plain text or HTML)
     * @param array $headers Additional headers (e.g. ['Reply-To: ...', 'Cc: ...'])
     * @param string|null $fromEmail Sender email address (defaults to class default or server domain)
     * @param string|null $fromName Sender display name
     * @param bool $isHtml Whether the body is HTML
     * @return array [bool $success, ?string $error]
     */
    public function sendMail(
        $to,
        string $subject,
        string $body,
        array $headers = [],
        ?string $fromEmail = null,
        ?string $fromName = null,
        bool $isHtml = false
    ): array {
        // Resolve sender
        $fromEmail = $fromEmail ?: $this->defaultFromEmail;
        if (!$fromEmail) {
            $host = $_SERVER['SERVER_NAME'] ?? gethostname() ?: 'localhost';
            $fromEmail = 'noreply@' . preg_replace('/^www\./i', '', $host);
        }
        $fromName = $fromName ?: $this->defaultFromName;

        // Resolve recipient(s)
        $recipients = is_array($to) ? $to : [$to];
        $recipientEmails = [];

        foreach ($recipients as $key => $val) {
            $recipientEmails[] = is_string($key) ? $key : $val;
        }

        // Open socket connection to local MTA
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, $this->timeout);
        if (!$socket) {
            return [false, "Failed to connect to local MTA at {$this->host}:{$this->port} - {$errstr} ({$errno})"];
        }

        stream_set_timeout($socket, $this->timeout);

        $read = function () use ($socket): string {
            $response = '';
            while ($line = fgets($socket, 515)) {
                $response .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $response;
        };

        $command = function (string $cmd) use ($socket, $read): string {
            fputs($socket, $cmd . "\r\n");
            return $read();
        };

        // 1. Initial greeting
        $banner = $read();
        if (substr($banner, 0, 3) !== '220') {
            fclose($socket);
            return [false, "Invalid SMTP greeting: " . trim($banner)];
        }

        // 2. EHLO handshake
        $ehlo = $command("EHLO localhost");
        if (substr($ehlo, 0, 3) !== '250') {
            // Fallback to HELO
            $helo = $command("HELO localhost");
            if (substr($helo, 0, 3) !== '250') {
                fclose($socket);
                return [false, "SMTP HELO/EHLO handshake rejected: " . trim($ehlo)];
            }
        }

        // 3. MAIL FROM (Envelope Sender)
        $mailFromRes = $command("MAIL FROM:<" . $fromEmail . ">");
        if (substr($mailFromRes, 0, 3) !== '250') {
            fclose($socket);
            return [false, "MAIL FROM rejected: " . trim($mailFromRes)];
        }

        // 4. RCPT TO for each recipient
        foreach ($recipientEmails as $email) {
            $cleanEmail = trim($email);
            if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
                fclose($socket);
                return [false, "Invalid recipient address: {$cleanEmail}"];
            }

            $rcptRes = $command("RCPT TO:<" . $cleanEmail . ">");
            if (substr($rcptRes, 0, 3) !== '250' && substr($rcptRes, 0, 3) !== '251') {
                fclose($socket);
                return [false, "RCPT TO rejected for {$cleanEmail}: " . trim($rcptRes)];
            }
        }

        // 5. DATA command
        $dataRes = $command("DATA");
        if (substr($dataRes, 0, 3) !== '354') {
            fclose($socket);
            return [false, "DATA command rejected: " . trim($dataRes)];
        }

        // 6. Assemble RFC 5322 Headers
        $headerLines = [];
        $hasFrom = false;
        $hasTo = false;
        $hasSubject = false;
        $hasDate = false;
        $hasMime = false;
        $hasContentType = false;

        foreach ($headers as $h) {
            $trimmed = trim($h);
            if (stripos($trimmed, 'From:') === 0) $hasFrom = true;
            if (stripos($trimmed, 'To:') === 0) $hasTo = true;
            if (stripos($trimmed, 'Subject:') === 0) $hasSubject = true;
            if (stripos($trimmed, 'Date:') === 0) $hasDate = true;
            if (stripos($trimmed, 'MIME-Version:') === 0) $hasMime = true;
            if (stripos($trimmed, 'Content-Type:') === 0) $hasContentType = true;
            $headerLines[] = $trimmed;
        }

        if (!$hasDate) {
            $headerLines[] = 'Date: ' . date('r');
        }

        if (!$hasFrom) {
            $fromFormatted = $fromName ? '"' . addcslashes($fromName, '"\\') . '" <' . $fromEmail . '>' : $fromEmail;
            $headerLines[] = 'From: ' . $fromFormatted;
        }

        if (!$hasTo) {
            $toFormatted = implode(', ', $recipientEmails);
            $headerLines[] = 'To: ' . $toFormatted;
        }

        if (!$hasSubject) {
            $headerLines[] = 'Subject: ' . self::encodeSubject($subject);
        }

        if (!$hasMime) {
            $headerLines[] = 'MIME-Version: 1.0';
        }

        if (!$hasContentType) {
            $type = $isHtml ? 'text/html' : 'text/plain';
            $headerLines[] = "Content-Type: {$type}; charset=UTF-8";
            $headerLines[] = "Content-Transfer-Encoding: 8bit";
        }

        // 7. Dot-stuffing (RFC 5321 §4.5.2) to prevent premature termination
        $payloadBody = str_replace(["\r\n", "\r"], "\n", $body);
        $payloadBody = preg_replace('/^\./m', '..', $payloadBody);
        $payloadBody = str_replace("\n", "\r\n", $payloadBody);

        $payload = implode("\r\n", $headerLines) . "\r\n\r\n" . $payloadBody . "\r\n.\r\n";

        // Transmit message payload
        fputs($socket, $payload);
        $commitRes = $read();

        if (substr($commitRes, 0, 3) !== '250') {
            fclose($socket);
            return [false, "Message rejected by MTA: " . trim($commitRes)];
        }

        // 8. Graceful QUIT
        $command("QUIT");
        fclose($socket);

        return [true, null];
    }

    /**
     * Static helper for quick drop-in dispatch.
     */
    public static function send(
        $to,
        string $subject,
        string $message,
        array $headers = [],
        ?string $fromEmail = null,
        ?string $fromName = null,
        bool $isHtml = false
    ): bool {
        $mailer = new self();
        [$ok] = $mailer->sendMail($to, $subject, $message, $headers, $fromEmail, $fromName, $isHtml);
        return $ok;
    }

    protected static function encodeSubject(string $subject): string
    {
        return preg_match('/[^\x20-\x7E]/', $subject)
            ? '=?UTF-8?B?' . base64_encode($subject) . '?='
            : $subject;
    }
}

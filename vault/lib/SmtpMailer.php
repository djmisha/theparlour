<?php
declare(strict_types=1);

/**
 * Minimal authenticated SMTP client for PHP 8.3.
 * Supports implicit TLS on port 465 and STARTTLS on port 587.
 */
final class SmtpMailer
{
    private const TIMEOUT_SECONDS = 20;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $password,
    ) {
        if ($this->host === '' || $this->username === '' || $this->password === '') {
            throw new InvalidArgumentException('SMTP configuration is incomplete.');
        }
        if ($this->port !== 465 && $this->port !== 587) {
            throw new InvalidArgumentException('SMTP port must be 465 or 587.');
        }
        self::assertSafeHeaderValue($this->host, 'SMTP host');
        self::assertSafeMailbox($this->username, 'SMTP user');
    }

    /**
     * @param array{email: string, name?: string} $from
     * @param array{email: string, name?: string} $to
     * @param array{email: string, name?: string}|null $replyTo
     */
    public function send(
        array $from,
        array $to,
        string $subject,
        string $textBody,
        ?string $htmlBody = null,
        ?array $replyTo = null,
    ): void {
        $fromEmail = self::normalizeMailbox($from['email'] ?? '', 'From');
        $toEmail = self::normalizeMailbox($to['email'] ?? '', 'To');
        $fromName = self::normalizeDisplayName($from['name'] ?? '');
        $toName = self::normalizeDisplayName($to['name'] ?? '');
        $subject = self::normalizeSubject($subject);

        $replyToEmail = null;
        $replyToName = '';
        if ($replyTo !== null) {
            $replyToEmail = self::normalizeMailbox($replyTo['email'] ?? '', 'Reply-To');
            $replyToName = self::normalizeDisplayName($replyTo['name'] ?? '');
        }

        $socket = $this->connect();
        try {
            $this->expect($socket, [220], 'greeting');
            $ehloHost = $this->ehloHost();
            $this->command($socket, 'EHLO ' . $ehloHost, [250]);

            if ($this->port === 587) {
                $this->command($socket, 'STARTTLS', [220]);
                $crypto = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                if (!stream_socket_enable_crypto($socket, true, $crypto)) {
                    throw new RuntimeException('SMTP STARTTLS negotiation failed.');
                }
                $this->command($socket, 'EHLO ' . $ehloHost, [250]);
            }

            $this->authenticate($socket);
            $this->command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
            $this->command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
            $this->command($socket, 'DATA', [354]);

            $message = $this->buildMessage(
                $fromEmail,
                $fromName,
                $toEmail,
                $toName,
                $subject,
                $textBody,
                $htmlBody,
                $replyToEmail,
                $replyToName,
            );
            $this->write($socket, $message . "\r\n.\r\n");
            $this->expect($socket, [250], 'message body');
            $this->command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    /** @return resource */
    private function connect()
    {
        $remote = ($this->port === 465 ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
                'peer_name' => $this->host,
                'SNI_enabled' => true,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            $remote,
            $errno,
            $errstr,
            self::TIMEOUT_SECONDS,
            STREAM_CLIENT_CONNECT,
            $context,
        );

        if ($socket === false) {
            throw new RuntimeException('SMTP connection failed.');
        }

        stream_set_timeout($socket, self::TIMEOUT_SECONDS);
        return $socket;
    }

    /** @param resource $socket */
    private function authenticate($socket): void
    {
        try {
            $this->command($socket, 'AUTH LOGIN', [334]);
            $this->command($socket, base64_encode($this->username), [334]);
            $this->command($socket, base64_encode($this->password), [235]);
            return;
        } catch (RuntimeException) {
            $plain = base64_encode("\0" . $this->username . "\0" . $this->password);
            $this->command($socket, 'AUTH PLAIN ' . $plain, [235]);
        }
    }

    private function buildMessage(
        string $fromEmail,
        string $fromName,
        string $toEmail,
        string $toName,
        string $subject,
        string $textBody,
        ?string $htmlBody,
        ?string $replyToEmail,
        string $replyToName,
    ): string {
        $headers = [
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'From: ' . self::formatAddress($fromEmail, $fromName),
            'To: ' . self::formatAddress($toEmail, $toName),
            'Subject: ' . self::encodeHeader($subject),
            'MIME-Version: 1.0',
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@parloursociety.org>',
        ];

        if ($replyToEmail !== null) {
            $headers[] = 'Reply-To: ' . self::formatAddress($replyToEmail, $replyToName);
        }

        $textBody = self::normalizeBody($textBody);

        if ($htmlBody === null || $htmlBody === '') {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $body = chunk_split(base64_encode($textBody), 76, "\r\n");
        } else {
            $boundary = 'parlour_' . bin2hex(random_bytes(12));
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $htmlBody = self::normalizeBody($htmlBody);
            $body = '--' . $boundary . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($textBody), 76, "\r\n")
                . '--' . $boundary . "\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($htmlBody), 76, "\r\n")
                . '--' . $boundary . "--\r\n";
        }

        $raw = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        return self::dotStuff($raw);
    }

    /** @param resource $socket */
    private function command($socket, string $command, array $okCodes): string
    {
        $this->write($socket, $command . "\r\n");
        return $this->expect($socket, $okCodes, $command);
    }

    /** @param resource $socket */
    private function write($socket, string $data): void
    {
        $written = fwrite($socket, $data);
        if ($written === false || $written < strlen($data)) {
            throw new RuntimeException('SMTP write failed.');
        }
    }

    /**
     * @param resource $socket
     * @param list<int> $okCodes
     */
    private function expect($socket, array $okCodes, string $context): string
    {
        $response = '';
        while (($line = fgets($socket, 2048)) !== false) {
            $response .= $line;
            if (preg_match('/^\d{3} /', $line) === 1) {
                break;
            }
            $meta = stream_get_meta_data($socket);
            if (!empty($meta['timed_out'])) {
                throw new RuntimeException('SMTP timed out.');
            }
        }

        if ($response === '') {
            throw new RuntimeException('SMTP connection closed unexpectedly.');
        }

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $okCodes, true)) {
            throw new RuntimeException('SMTP rejected ' . $context . '.');
        }

        return $response;
    }

    private function ehloHost(): string
    {
        $host = gethostname();
        if (!is_string($host) || $host === '' || preg_match('/[\r\n]/', $host) === 1) {
            return 'vault.parloursociety.org';
        }
        return $host;
    }

    public static function assertSafeHeaderValue(string $value, string $label): void
    {
        if ($value === '' || preg_match('/[\r\n\0]/', $value) === 1) {
            throw new InvalidArgumentException($label . ' contains invalid characters.');
        }
    }

    public static function assertSafeMailbox(string $email, string $label): void
    {
        self::assertSafeHeaderValue($email, $label);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException($label . ' is not a valid email address.');
        }
    }

    private static function normalizeMailbox(string $email, string $label): string
    {
        $email = trim($email);
        self::assertSafeMailbox($email, $label);
        return $email;
    }

    private static function normalizeDisplayName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }
        if (preg_match('/[\r\n\0]/', $name) === 1) {
            throw new InvalidArgumentException('Display name contains invalid characters.');
        }
        return $name;
    }

    private static function normalizeSubject(string $subject): string
    {
        $subject = trim($subject);
        self::assertSafeHeaderValue($subject, 'Subject');
        return $subject;
    }

    private static function normalizeBody(string $body): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        return str_replace("\n", "\r\n", $body);
    }

    private static function formatAddress(string $email, string $name): string
    {
        if ($name === '') {
            return '<' . $email . '>';
        }
        return self::encodeHeader($name) . ' <' . $email . '>';
    }

    private static function encodeHeader(string $value): string
    {
        if (preg_match('/^[\x20-\x7E]*$/', $value) === 1) {
            return $value;
        }
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    private static function dotStuff(string $message): string
    {
        return preg_replace('/^\./m', '..', $message) ?? $message;
    }
}

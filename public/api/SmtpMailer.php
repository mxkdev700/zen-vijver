<?php

declare(strict_types=1);

final class SmtpMailer
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $username,
        private readonly string $password,
    ) {
    }

    /**
     * @param list<string> $to
     */
    public function send(
        array $to,
        string $fromEmail,
        string $fromName,
        string $subject,
        string $textBody,
        ?string $replyTo = null,
    ): void {
        $to = array_values(array_filter(array_map('trim', $to)));
        if ($to === []) {
            throw new RuntimeException('No recipients provided.');
        }

        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            'tcp://' . $this->host . ':' . $this->port,
            $errno,
            $errstr,
            20,
            STREAM_CLIENT_CONNECT,
        );

        if ($socket === false) {
            throw new RuntimeException('SMTP connection failed: ' . $errstr);
        }

        stream_set_timeout($socket, 20);

        try {
            $this->expect($socket, 220);
            $this->command($socket, 'EHLO zenvijver.nl', 250);
            $this->command($socket, 'STARTTLS', 220);

            $crypto = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true) {
                throw new RuntimeException('SMTP STARTTLS failed.');
            }

            $this->command($socket, 'EHLO zenvijver.nl', 250);
            $this->command($socket, 'AUTH LOGIN', 334);
            $this->command($socket, base64_encode($this->username), 334);
            $this->command($socket, base64_encode($this->password), 235);
            $this->command($socket, 'MAIL FROM:<' . $fromEmail . '>', 250);

            foreach ($to as $recipient) {
                $this->command($socket, 'RCPT TO:<' . $recipient . '>', 250);
            }

            $this->command($socket, 'DATA', 354);

            $headers = [
                'Date: ' . date('r'),
                'From: ' . $this->formatAddress($fromEmail, $fromName),
                'To: ' . implode(', ', $to),
                'Subject: ' . $this->encodeHeader($subject),
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];

            if ($replyTo !== null && $replyTo !== '') {
                $headers[] = 'Reply-To: <' . $replyTo . '>';
            }

            $body = preg_replace("/\r\n|\r|\n/", "\r\n", $textBody) ?? $textBody;
            $body = preg_replace("/^\./m", '..', $body) ?? $body;

            $message = implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n.";
            fwrite($socket, $message . "\r\n");
            $this->expect($socket, 250);
            $this->command($socket, 'QUIT', 221);
        } finally {
            fclose($socket);
        }
    }

    private function formatAddress(string $email, string $name): string
    {
        $safeName = trim($name);
        if ($safeName === '') {
            return '<' . $email . '>';
        }

        return $this->encodeHeader($safeName) . ' <' . $email . '>';
    }

    private function encodeHeader(string $value): string
    {
        if (preg_match('/^[\x20-\x7E]+$/', $value) === 1) {
            return $value;
        }

        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    /** @param resource $socket */
    private function command($socket, string $command, int $expectedCode): void
    {
        fwrite($socket, $command . "\r\n");
        $this->expect($socket, $expectedCode);
    }

    /** @param resource $socket */
    private function expect($socket, int $expectedCode): void
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }

        $code = (int) substr($response, 0, 3);
        if ($code !== $expectedCode) {
            throw new RuntimeException(
                'Unexpected SMTP response (' . $code . '): ' . trim($response),
            );
        }
    }
}

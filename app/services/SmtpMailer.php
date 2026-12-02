<?php

declare(strict_types=1);

final class SmtpMailer
{
    public function sendPasswordReset(string $email, string $name, string $resetUrl): void
    {
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || filter_var(SMTP_FROM, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/[\r\n]/', SMTP_HOST)
            || preg_match('/[\r\n]/', SMTP_NAME)
        ) {
            throw new RuntimeException('Konfigurasi atau alamat email tidak valid.');
        }

        $host = SMTP_HOST;
        $port = SMTP_PORT;
        $transport = $port === 465 ? 'ssl://' : 'tcp://';
        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
            ],
        ]);
        $errorNumber = 0;
        $errorMessage = '';
        $socket = @stream_socket_client(
            $transport . $host . ':' . $port,
            $errorNumber,
            $errorMessage,
            15,
            STREAM_CLIENT_CONNECT,
            $context
        );
        if ($socket === false) {
            throw new RuntimeException('Tidak dapat terhubung ke server email (' . $errorNumber . ').');
        }

        stream_set_timeout($socket, 15);
        try {
            $this->readResponse($socket, [220]);
            $this->sendCommand($socket, 'EHLO localhost', [250]);
            if ($port !== 465) {
                $this->sendCommand($socket, 'STARTTLS', [220]);
                if (stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new RuntimeException('Koneksi TLS ke server email gagal.');
                }
                $this->sendCommand($socket, 'EHLO localhost', [250]);
            }

            $this->sendCommand($socket, 'AUTH LOGIN', [334]);
            $this->sendCommand($socket, base64_encode(SMTP_USER), [334]);
            $this->sendCommand($socket, base64_encode(SMTP_PASS), [235]);
            $this->sendCommand($socket, 'MAIL FROM:<' . SMTP_FROM . '>', [250]);
            $this->sendCommand($socket, 'RCPT TO:<' . $email . '>', [250, 251]);
            $this->sendCommand($socket, 'DATA', [354]);

            $safeName = str_replace(["\r", "\n"], '', $name);
            $subject = '=?UTF-8?B?' . base64_encode('Reset password akun HPII') . '?=';
            $fromName = '=?UTF-8?B?' . base64_encode(SMTP_NAME) . '?=';
            $body = "Halo {$safeName},\r\n\r\n"
                . "Kami menerima permintaan untuk mengatur ulang password akun HPII Anda.\r\n"
                . "Buka tautan berikut dalam 30 menit untuk membuat password baru:\r\n\r\n"
                . $resetUrl . "\r\n\r\n"
                . "Jika Anda tidak meminta reset password, abaikan email ini. Password Anda tidak akan berubah.\r\n";
            $message = 'Date: ' . date(DATE_RFC2822) . "\r\n"
                . 'From: ' . $fromName . ' <' . SMTP_FROM . ">\r\n"
                . 'To: <' . $email . ">\r\n"
                . 'Subject: ' . $subject . "\r\n"
                . "MIME-Version: 1.0\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($body), 76, "\r\n");
            $this->write($socket, $message . "\r\n.\r\n");
            $this->readResponse($socket, [250]);
            $this->write($socket, "QUIT\r\n");
            $this->readResponse($socket, [221]);
        } finally {
            fclose($socket);
        }
    }

    private function sendCommand($socket, string $command, array $expectedCodes): void
    {
        $this->write($socket, $command . "\r\n");
        $this->readResponse($socket, $expectedCodes);
    }

    private function write($socket, string $data): void
    {
        $length = strlen($data);
        $offset = 0;
        while ($offset < $length) {
            $written = fwrite($socket, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new RuntimeException('Pengiriman email gagal.');
            }
            $offset += $written;
        }
    }

    private function readResponse($socket, array $expectedCodes): void
    {
        $responseCode = null;
        while (($line = fgets($socket, 515)) !== false) {
            if (preg_match('/^(\d{3}) /', $line, $matches)) {
                $responseCode = (int)$matches[1];
                break;
            }
        }

        if ($responseCode === null || !in_array($responseCode, $expectedCodes, true)) {
            throw new RuntimeException('Server email menolak permintaan SMTP.');
        }
    }
}

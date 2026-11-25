<?php
// Test-only loopback SMTP sink. Never sends external email.
if (PHP_SAPI !== 'cli') exit;
$server = stream_socket_server('tcp://127.0.0.1:' . $argv[1], $errno, $errstr);
if (!$server) exit(1);
while ($socket = @stream_socket_accept($server, 30)) {
    fwrite($socket, "220 localhost test SMTP\r\n"); $data = false; $message = '';
    while (($line = fgets($socket)) !== false) {
        if ($data) {
            if (rtrim($line) === '.') { file_put_contents($argv[2], $message); fwrite($socket, "250 queued\r\n"); $data = false; }
            else $message .= $line;
        } elseif (str_starts_with($line, 'EHLO') || str_starts_with($line, 'HELO')) fwrite($socket, "250 localhost\r\n");
        elseif (str_starts_with($line, 'DATA')) { fwrite($socket, "354 send message\r\n"); $data = true; }
        elseif (str_starts_with($line, 'QUIT')) { fwrite($socket, "221 bye\r\n"); break; }
        else fwrite($socket, "250 OK\r\n");
    }
    fclose($socket);
}

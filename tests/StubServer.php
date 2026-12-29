<?php

declare(strict_types=1);

namespace Shrinkee\Tests;

/** Starts `php -S` with the stub router and reads back what it recorded. */
final class StubServer
{
    private mixed $process = null;
    private string $dir;
    public string $url;

    public function start(): void
    {
        $this->dir = sys_get_temp_dir() . '/shrinkee-stub-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = (string) stream_socket_get_name($socket, false);
        $port = (int) substr($name, (int) strrpos($name, ':') + 1);
        fclose($socket);
        $this->url = 'http://127.0.0.1:' . $port;
        $command = [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/stub/router.php'];
        $streams = [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']];
        $environment = ['STUB_DIR' => $this->dir, 'PHP_CLI_SERVER_WORKERS' => '8', 'PATH' => (string) getenv('PATH')];
        $this->process = proc_open($command, $streams, $pipes, null, $environment);
        for ($i = 0; $i < 100; $i++) {
            $conn = @fsockopen('127.0.0.1', $port);
            if ($conn !== false) {
                fclose($conn);

                return;
            }
            usleep(50_000);
        }
        throw new \RuntimeException('The stub did not start');
    }

    public function scenario(string $scenario): void
    {
        $options = ['method' => 'POST', 'header' => 'Content-Type: text/plain', 'content' => $scenario];
        $context = stream_context_create(['http' => $options]);
        file_get_contents($this->url . '/__scenario', false, $context);
    }

    /** @return list<array<string, mixed>> */
    public function requests(): array
    {
        $lines = array_filter(explode("\n", (string) @file_get_contents($this->dir . '/requests.jsonl')));

        return array_map(static fn(string $line): array => json_decode($line, true), array_values($lines));
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
    }
}

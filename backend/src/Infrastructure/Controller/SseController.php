<?php

declare(strict_types=1);

namespace App\Infrastructure\Controller;

use Redis;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

final class SseController
{
    private const MAX_CONNECTION_DURATION_SECONDS = 900;
    private const HEARTBEAT_INTERVAL_SECONDS = 30;

    public function __construct(
        private Redis $redis
    ) {
    }

    #[Route('/events/{physicianId}', name: 'sse_events', methods: ['GET'])]
    public function __invoke(string $physicianId): Response
    {
        $response = new StreamedResponse(function () use ($physicianId): void {
            header('Content-Type: text/event-stream');
            header('Cache-Control: no-cache');
            header('Connection: keep-alive');
            header('X-Accel-Buffering: no');

            ignore_user_abort(false);

            $startTime = time();
            $lastHeartbeat = $startTime;

            echo ":ok\n\n";
            flush();

            $channel = sprintf('physician:%s:events', $physicianId);

            if (function_exists('pcntl_signal')) {
                pcntl_signal(SIGTERM, function (): void {
                    exit;
                });
                pcntl_signal(SIGINT, function (): void {
                    exit;
                });
            }

            $this->redis->subscribe([$channel], function ($redis, $channel, $message) use ($startTime, &$lastHeartbeat): void {
                if (!is_string($message)) {
                    return;
                }

                if (connection_aborted()) {
                    exit;
                }

                $data = json_decode($message, true);
                if (is_array($data)) {
                    $type = is_string($data['type'] ?? null) ? $data['type'] : 'UPDATE';
                    $payload = is_array($data['payload'] ?? null) ? $data['payload'] : [];
                    echo 'event: '.$type."\n";
                    echo 'data: '.json_encode($payload)."\n\n";
                    flush();
                }

                $lastHeartbeat = time();
                $this->sendHeartbeatIfNeeded($startTime, $lastHeartbeat);
            });
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('Connection', 'keep-alive');

        return $response;
    }

    private function sendHeartbeatIfNeeded(int $startTime, int $lastHeartbeat): void
    {
        $elapsed = time() - $startTime;
        if ($elapsed >= self::MAX_CONNECTION_DURATION_SECONDS) {
            echo ":max_duration_reached\n\n";
            flush();
            exit;
        }

        $sinceLastHeartbeat = time() - $lastHeartbeat;
        if ($sinceLastHeartbeat >= self::HEARTBEAT_INTERVAL_SECONDS) {
            echo ":heartbeat\n\n";
            flush();
        }
    }
}

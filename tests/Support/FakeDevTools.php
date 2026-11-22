<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Support;

use LifeAstroApi\Pdf\Engine\ChromePdfEngine;
use LifeAstroApi\Pdf\Engine\WebSocketClient;

/**
 * A ChromePdfEngine wired to a socket pair instead of a browser: the DevTools answers are written
 * beforehand, and what the engine sent is read afterwards. Unix only.
 */
final class FakeDevTools
{
    public readonly ChromePdfEngine $engine;

    /** @var resource */
    private $peer;

    /** @param bool $printAnswers False: printing never finishes (half an answer arrives). */
    public function __construct(bool $printAnswers = true)
    {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        if ($pair === false) {
            throw new \RuntimeException('No socket pair');
        }
        [$mine, $this->peer] = $pair;
        $wsClass = new \ReflectionClass(WebSocketClient::class);
        $ws = $wsClass->newInstanceWithoutConstructor();
        $wsClass->getConstructor()?->invoke($ws, $mine);
        $engineClass = new \ReflectionClass(ChromePdfEngine::class);
        $engine = $engineClass->newInstanceWithoutConstructor();
        $engineClass->getConstructor()?->invoke($engine, $ws);
        $this->engine = $engine;

        $results = [
            ['targetId' => 'target'],
            ['sessionId' => 'session'],
            (object) [],
            ['frameTree' => ['frame' => ['id' => 'frame']]],
            (object) [],
            (object) [],
        ];
        if ($printAnswers) {
            $results[] = ['data' => base64_encode('%PDF-fake')];
            $results[] = (object) [];
        }
        foreach ($results as $i => $result) {
            $text = json_encode(['id' => $i + 1, 'result' => $result], JSON_THROW_ON_ERROR);
            $size = \strlen($text) < 126 ? \chr(\strlen($text)) : \chr(126) . pack('n', \strlen($text));
            fwrite($this->peer, "\x81" . $size . $text);
        }
        if (!$printAnswers) {
            fwrite($this->peer, "\x81\x0Aab");
        }
    }

    /**
     * The commands the engine sent (it is closed first), by method name.
     *
     * @return array<string, array<mixed>>
     */
    public function sent(): array
    {
        $this->engine->close();
        stream_set_blocking($this->peer, false);
        $bytes = (string) stream_get_contents($this->peer);
        $out = [];
        $at = 0;
        while ($at + 2 <= \strlen($bytes)) {
            $opcode = \ord($bytes[$at]) & 0x0F;
            $length = \ord($bytes[$at + 1]) & 0x7F;
            $at += 2;
            if ($length === 126) {
                $length = (\ord($bytes[$at]) << 8) | \ord($bytes[$at + 1]);
                $at += 2;
            }
            $mask = substr($bytes, $at, 4);
            $payload = substr($bytes, $at + 4, $length);
            $at += 4 + $length;
            $payload ^= substr(str_repeat($mask, intdiv($length, 4) + 1), 0, $length);
            if ($opcode !== 0x1) {
                continue;
            }
            $command = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
            $method = \is_array($command) ? ($command['method'] ?? null) : null;
            $params = \is_array($command) ? ($command['params'] ?? null) : null;
            if (\is_string($method) && \is_array($params)) {
                $out[$method] = $params;
            }
        }

        return $out;
    }
}

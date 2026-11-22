<?php

declare(strict_types=1);

namespace LifeAstroApi\Tests\Pdf;

use LifeAstroApi\Pdf\Engine\ChromePdfEngine;
use LifeAstroApi\Pdf\Engine\PdfException;
use LifeAstroApi\Pdf\Engine\WebSocketClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** The browser process: clear errors, timeouts, and nothing left behind. */
final class ChromeProcessTest extends TestCase
{
    public function testAMissingBrowserSaysWhatToInstallAndLeavesNothingBehind(): void
    {
        $browser = var_export(__DIR__ . '/no-such-browser', true);
        [$output, $left] = $this->runInOwnTempDir(
            "try { \\LifeAstroApi\\Pdf\\Engine\\ChromePdfEngine::launch(executablePath: {$browser}, timeout: 5.0); }"
            . ' catch (\Throwable $e) { echo $e->getMessage(); }',
        );
        self::assertStringContainsString('no-such-browser', $output);
        self::assertMatchesRegularExpression('/Install (Google Chrome|Chromium)/', $output);
        self::assertStringContainsString('CHROME_PATH', $output);
        self::assertStringContainsString('GotenbergPdfEngine', $output);
        self::assertSame([], $left, 'neither a profile nor a log');
    }

    public function testLaunchGivesUpAfterItsTimeoutAndLeavesNothingBehind(): void
    {
        if (\DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Uses a shell script as the browser.');
        }
        $script = (string) tempnam(sys_get_temp_dir(), 'lifeastro-hung-browser-');
        file_put_contents($script, "#!/bin/sh\nexec sleep 20\n");
        chmod($script, 0o700);
        $browser = var_export($script, true);
        $start = microtime(true);
        try {
            [$output, $left] = $this->runInOwnTempDir(
                "try { \\LifeAstroApi\\Pdf\\Engine\\ChromePdfEngine::launch(executablePath: {$browser}, timeout: 0.5);"
                . ' }'
                . ' catch (\Throwable $e) { echo $e->getMessage(); }',
            );
        } finally {
            unlink($script);
        }
        self::assertStringContainsString('did not start in', $output);
        self::assertLessThan(10.0, microtime(true) - $start);
        self::assertSame([], $left, 'neither a profile nor a log');
    }

    public function testATimeoutInsideAFrameEndsTheConnection(): void
    {
        if (\DIRECTORY_SEPARATOR === '\\') {
            self::markTestSkipped('Uses a Unix socket pair.');
        }
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        self::assertIsArray($pair);
        [$mine, $peer] = $pair;
        $class = new \ReflectionClass(WebSocketClient::class);
        $ws = $class->newInstanceWithoutConstructor();
        $class->getConstructor()?->invoke($ws, $mine);

        // A frame of 10 bytes of which 3 arrive.
        fwrite($peer, "\x81\x0Aabc");
        try {
            $ws->receive(microtime(true) + 0.2);
            self::fail('receive() must time out');
        } catch (PdfException $e) {
            self::assertStringContainsString('Timed out', $e->getMessage());
        }
        self::assertFalse($ws->isOpen());
        fclose($peer);
    }

    public function testASignalOnlyInterruptsTheWait(): void
    {
        if (!\function_exists('pcntl_async_signals') || !\function_exists('pcntl_alarm')) {
            self::markTestSkipped('Needs the pcntl extension.');
        }
        [$output] = $this->runInOwnTempDir(
            '$pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);'
            . '$class = new ReflectionClass(\LifeAstroApi\Pdf\Engine\WebSocketClient::class);'
            . '$ws = $class->newInstanceWithoutConstructor(); $class->getConstructor()->invoke($ws, $pair[0]);'
            . 'pcntl_async_signals(true); pcntl_signal(SIGALRM, static fn () => null); pcntl_alarm(1);'
            . 'try { $ws->receive(microtime(true) + 1.6); } catch (\Throwable $e) { echo $e->getMessage(); }',
        );
        self::assertSame('Timed out waiting for the browser', $output);
    }

    public function testAnExceptionFromASignalDuringLaunchLeavesNothingBehind(): void
    {
        if (!\function_exists('pcntl_async_signals') || !\function_exists('pcntl_alarm')) {
            self::markTestSkipped('Needs the pcntl extension.');
        }
        $script = (string) tempnam(sys_get_temp_dir(), 'lifeastro-hung-browser-');
        file_put_contents($script, "#!/bin/sh\nexec sleep 20\n");
        chmod($script, 0o700);
        $start = microtime(true);
        try {
            [$output, $left] = $this->runInOwnTempDir(
                'pcntl_async_signals(true);'
                . 'pcntl_signal(SIGALRM, static function () { throw new RuntimeException("cancelled"); });'
                . 'pcntl_alarm(1);'
                . 'try { \LifeAstroApi\Pdf\Engine\ChromePdfEngine::launch(executablePath: '
                . var_export($script, true) . '); } catch (\Throwable $e) { echo $e->getMessage(); }',
            );
        } finally {
            unlink($script);
        }
        self::assertSame('cancelled', $output);
        self::assertSame([], $left);
        self::assertLessThan(10.0, microtime(true) - $start, 'the browser was stopped, not waited for');
    }

    #[Group('chrome')]
    public function testCloseDuringAPrint(): void
    {
        if (!\function_exists('pcntl_async_signals') || !\function_exists('pcntl_alarm')) {
            self::markTestSkipped('Needs the pcntl extension.');
        }
        [$output, $left] = $this->runWithBrowser(
            'pcntl_async_signals(true); pcntl_signal(SIGALRM, static function () use ($engine) { $engine->close(); });'
            . 'pcntl_alarm(1);'
            // A page that never finishes loading, so close() always lands inside the print.
            . 'try { $engine->htmlToPdf("<p>x</p><script>for (;;) {}</script>"); echo "printed"; }'
            . ' catch (\Throwable $e) { echo get_class($e); }',
        );
        self::assertSame('LifeAstroApi\Pdf\Engine\PdfException', $output);
        self::assertSame([], $left);
    }

    #[Group('chrome')]
    public function testClosingRemovesTheProfileAndTheLog(): void
    {
        [$output, $left] = $this->runWithBrowser(
            'echo substr($engine->htmlToPdf("<p>x</p>"), 0, 5); $engine->close();',
        );
        self::assertStringContainsString('%PDF-', $output);
        self::assertSame([], $left);
    }

    #[Group('chrome')]
    public function testAFatalErrorStillClosesTheBrowserAndRemovesItsProfile(): void
    {
        [$output, $left] = $this->runWithBrowser(
            'echo "\n"; ini_set("memory_limit", "16M"); $x = str_repeat("x", 64 << 20);',
        );
        self::assertStringContainsString('Allowed memory size', $output);
        self::assertSame([], $left);
    }

    public function testAFatalErrorDuringLaunchStopsTheBrowserAndRemovesItsProfile(): void
    {
        if (!\function_exists('pcntl_async_signals') || !\function_exists('posix_kill')) {
            self::markTestSkipped('Needs the pcntl and posix extensions.');
        }
        $script = (string) tempnam(sys_get_temp_dir(), 'lifeastro-hung-browser-');
        file_put_contents($script, "#!/bin/sh\necho $$ > '{$script}.pid'\nexec sleep 20\n");
        chmod($script, 0o700);
        try {
            [$output, $left] = $this->runInOwnTempDir(
                'error_reporting(E_ALL & ~E_DEPRECATED); pcntl_async_signals(true);'
                . 'pcntl_signal(SIGALRM, static function () { trigger_error("fatal in launch", E_USER_ERROR); });'
                . 'pcntl_alarm(1); \LifeAstroApi\Pdf\Engine\ChromePdfEngine::launch(executablePath: '
                . var_export($script, true) . ');',
            );
            $alive = self::stopIfAlive((int) file_get_contents($script . '.pid'));
        } finally {
            unlink($script);
            @unlink($script . '.pid');
        }
        self::assertStringContainsString('fatal in launch', $output);
        self::assertFalse($alive, 'the browser is still running');
        self::assertSame([], $left);
    }

    /** @return iterable<string, array{int, string}> */
    public static function timeLimits(): iterable
    {
        yield 'no limit stays no limit' => [0, '0'];
        yield 'a long limit is not shortened' => [120, '120'];
        yield 'a short limit leaves time for the clean-up' => [3, '10'];
    }

    #[DataProvider('timeLimits')]
    public function testTheCleanUpKeepsTheTimeLimitOfTheApp(int $limit, string $seen): void
    {
        if (!\function_exists('pcntl_async_signals') || !\function_exists('posix_kill')) {
            self::markTestSkipped('Needs the pcntl and posix extensions.');
        }
        $script = (string) tempnam(sys_get_temp_dir(), 'lifeastro-hung-browser-');
        file_put_contents($script, "#!/bin/sh\nexec sleep 20\n");
        chmod($script, 0o700);
        try {
            // A fatal error while a browser runs, and a shutdown function of the app after the SDK's.
            [$output, $left] = $this->runInOwnTempDir(
                "set_time_limit({$limit});"
                . 'error_reporting(E_ALL & ~E_DEPRECATED); pcntl_async_signals(true);'
                . 'pcntl_signal(SIGALRM, static function () {'
                . ' register_shutdown_function(static fn () => print("limit=" . ini_get("max_execution_time") . ";"));'
                . ' trigger_error("fatal", E_USER_ERROR); });'
                . 'pcntl_alarm(1); \LifeAstroApi\Pdf\Engine\ChromePdfEngine::launch(executablePath: '
                . var_export($script, true) . ');',
            );
        } finally {
            unlink($script);
        }
        self::assertStringContainsString("limit={$seen};", $output);
        self::assertSame([], $left);
    }

    #[Group('chrome')]
    public function testTheTimeLimitStillStopsABrowserThatDoesNotAnswer(): void
    {
        $this->assertFrozenBrowserIsCleanedUp('set_time_limit(1); for (;;) {}');
    }

    #[Group('chrome')]
    public function testTheTimeLimitDuringCloseLeavesNothingBehind(): void
    {
        $this->assertFrozenBrowserIsCleanedUp('set_time_limit(1); $engine->close();');
    }

    #[Group('chrome')]
    public function testAForkedChildLeavesTheBrowserToItsParent(): void
    {
        if (!\function_exists('pcntl_fork') || !\function_exists('posix_kill')) {
            self::markTestSkipped('Needs the pcntl and posix extensions.');
        }
        [$output, $left] = $this->runWithBrowser(
            '$pid = pcntl_fork(); if ($pid === 0) { $engine->close(); posix_kill(getmypid(), 9); } '
            . 'pcntl_waitpid($pid, $status); '
            . 'echo "\n", substr($engine->htmlToPdf("<p>parent</p>"), 0, 5); $engine->close();',
        );
        self::assertStringContainsString('%PDF-', $output);
        self::assertSame([], $left);
    }

    /** Run `$code` after the browser of this test's own PHP process stopped answering (SIGSTOP). */
    private function assertFrozenBrowserIsCleanedUp(string $code): void
    {
        if (!\function_exists('posix_kill') || !\defined('SIGSTOP')) {
            self::markTestSkipped('Needs the pcntl and posix extensions.');
        }
        [$output, $left] = $this->runWithBrowser(
            '$process = (new ReflectionProperty($engine, "process"))->getValue($engine);'
            . '$pid = proc_get_status($process)["pid"]; echo "browser=$pid\n";'
            . 'posix_kill($pid, SIGSTOP);' . $code,
        );
        preg_match('/browser=(\d+)/', $output, $match);
        $alive = self::stopIfAlive((int) ($match[1] ?? 0));
        self::assertFalse($alive, 'the browser is still running');
        self::assertSame([], $left);
    }

    /** Whether a process a test started is still running; it is stopped if so. */
    private static function stopIfAlive(int $pid): bool
    {
        self::assertGreaterThan(1, $pid);

        return posix_kill($pid, 0) && posix_kill($pid, 9);
    }

    /**
     * Run `$code` in a PHP process that has launched an engine.
     *
     * @return array{string, list<string>} Its output and what it left in its temp directory.
     */
    private function runWithBrowser(string $code): array
    {
        if (ChromePdfEngine::findChromeExecutable() === null) {
            self::markTestSkipped('No Chrome, Chromium or Edge found.');
        }

        return $this->runInOwnTempDir(
            '$engine = \LifeAstroApi\Pdf\Engine\ChromePdfEngine::launch();' . $code,
        );
    }

    /**
     * Run `$code` in a PHP process with an empty temp directory of its own.
     *
     * @return array{string, list<string>} Its output and the engine's files left in that directory.
     */
    private function runInOwnTempDir(string $code): array
    {
        $temp = sys_get_temp_dir() . \DIRECTORY_SEPARATOR . 'lifeastro-test-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($temp, 0o700));
        $environment = getenv();
        foreach (['TMPDIR', 'TMP', 'TEMP'] as $name) {
            $environment[$name] = $temp;
        }
        $script = 'require ' . var_export(\dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';'
            . 'if (realpath(sys_get_temp_dir()) !== realpath(getenv("TMPDIR"))) { echo "WRONG TEMP DIR"; exit; }'
            . $code;
        $command = [
            PHP_BINARY,
            '-d',
            'sys_temp_dir=' . $temp,
            '-d',
            'display_errors=1',
            '-d',
            'log_errors=0',
            '-r',
            $script,
        ];
        // display_errors sends PHP's fatal error to the output pipe too.
        $null = \DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['file', $null, 'a']], $pipes, null, $environment);
        self::assertIsResource($process);
        self::assertIsResource($pipes[1] ?? null);
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);
        self::assertStringNotContainsString('WRONG TEMP DIR', $output);

        $left = [];
        foreach (scandir($temp) ?: [] as $name) {
            if (str_starts_with($name, 'lifeastro-')) {
                $left[] = $name;
            }
        }
        self::removeTree($temp);

        return [$output, $left];
    }

    private static function removeTree(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $name) {
                if ($name !== '.' && $name !== '..') {
                    self::removeTree($path . \DIRECTORY_SEPARATOR . $name);
                }
            }
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
}

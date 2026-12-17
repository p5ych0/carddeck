<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Examples;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TrainerWrapperTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/carddeck-wrapper-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
        mkdir($this->directory . '/private', 0700);
        mkdir($this->directory . '/bin', 0700);
        symlink($this->directory . '/private', $this->directory . '/link');
        file_put_contents($this->directory . '/bin/docker', <<<'SH'
#!/bin/sh
printf '%s\n' "$@" > "$CARDDECK_WRAPPER_TRACE"
SH);
        chmod($this->directory . '/bin/docker', 0700);
    }

    protected function tearDown(): void
    {
        foreach (['trace', 'link', 'bin/docker'] as $name) {
            if (file_exists($this->directory . '/' . $name) || is_link($this->directory . '/' . $name)) {
                unlink($this->directory . '/' . $name);
            }
        }
        rmdir($this->directory . '/bin');
        rmdir($this->directory . '/private');
        rmdir($this->directory);
    }

    public static function invalidPaths(): iterable
    {
        yield 'symlink' => ['link'];
        yield 'symlink slash' => ['link/'];
        yield 'symlink repeated slash' => ['link//'];
        yield 'empty' => [''];
        yield 'filesystem root' => ['/'];
        yield 'relative' => ['relative'];
    }

    #[DataProvider('invalidPaths')]
    public function testUnsafePathIsRejectedBeforeInvokingDocker(string $path): void
    {
        $state = str_starts_with($path, 'link') ? $this->directory . '/' . $path : $path;
        [$status, $stdout, $stderr] = $this->invoke($state);
        self::assertSame(2, $status);
        self::assertSame('', $stdout);
        self::assertNotSame('', $stderr);
        self::assertFileDoesNotExist($this->directory . '/trace');
    }

    public function testValidTrailingSlashIsNormalizedBeforeMounting(): void
    {
        [$status, $stdout, $stderr] = $this->invoke($this->directory . '/private//');
        self::assertSame(0, $status, $stderr);
        self::assertSame('', $stdout);
        $arguments = file($this->directory . '/trace', FILE_IGNORE_NEW_LINES);
        self::assertContains($this->directory . '/private:/state:rw', $arguments);
        self::assertNotContains($this->directory . '/private//:/state:rw', $arguments);
    }

    /** @return array{int, string, string} */
    private function invoke(string $state): array
    {
        // Preserve an explicitly empty value, which proc_open's environment map omits.
        $process = proc_open(
            ['/usr/bin/env', 'CARDDECK_STATE_DIR=' . $state,
                '/bin/bash', dirname(__DIR__, 2) . '/scripts/trainer.sh', 'help'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            [...getenv(),
                'CARDDECK_WRAPPER_TRACE' => $this->directory . '/trace',
                'PATH' => $this->directory . '/bin:' . getenv('PATH')],
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start the wrapper test.');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }
}

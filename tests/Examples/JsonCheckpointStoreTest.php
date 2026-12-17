<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Examples;

use DomainException;
use FilesystemIterator;
use InvalidArgumentException;
use OutOfBoundsException;
use P5ych0\CardDeck\Examples\Trainer\JsonCheckpointStore;
use P5ych0\CardDeck\Examples\Trainer\TrainingDeal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class JsonCheckpointStoreTest extends TestCase
{
    private string $root;
    private string $directory;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/carddeck-store-' . bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
        $this->directory = $this->root . '/private';
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            if ($file->isDir() && !$file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($this->root);
    }

    public function testFreshStoreRestoresTheSameFutureDealFromPrivateJson(): void
    {
        $exercise = self::exercise();
        $exercise->dealNextRound();
        $exercise->dealNextRound();
        $store = new JsonCheckpointStore($this->directory);
        $store->create('exercise-1', $exercise);
        $path = $this->directory . '/exercise-1.json';
        self::assertSame($exercise->checkpoint(), json_decode(file_get_contents($path), true, 64, JSON_THROW_ON_ERROR));
        self::assertSame(0700, fileperms($this->directory) & 0777);
        self::assertSame(0600, fileperms($path) & 0777);
        self::assertSame(1, lstat($path)['nlink']);
        self::assertSame(0600, fileperms($this->directory . '/.exercise-1.lock') & 0777);

        $restored = (new JsonCheckpointStore($this->directory))->load('exercise-1');
        $exercise->finish();
        $restored->finish();
        self::assertSame($exercise->checkpoint(), $restored->checkpoint());
        self::assertSame([], glob($this->directory . '/.checkpoint-*'));
    }

    public function testCreateNeverReplacesAnExistingCheckpoint(): void
    {
        $store = new JsonCheckpointStore($this->directory);
        $store->create('saved', self::exercise());
        $before = file_get_contents($this->directory . '/saved.json');
        $other = self::exercise();
        $other->finish();
        $this->expectException(DomainException::class);
        try {
            $store->create('saved', $other);
        } finally {
            self::assertSame($before, file_get_contents($this->directory . '/saved.json'));
        }
    }

    public function testFailedOperationPreservesBytesAndReleasesTheLock(): void
    {
        $store = new JsonCheckpointStore($this->directory);
        $store->create('saved', self::exercise());
        $before = file_get_contents($this->directory . '/saved.json');
        $error = new RuntimeException('Operation failed.');
        try {
            $store->update('saved', static function (TrainingDeal $deal) use ($error): void {
                $deal->dealNextRound();
                throw $error;
            });
            self::fail('A failing operation was accepted.');
        } catch (RuntimeException $actual) {
            self::assertSame($error, $actual);
        }
        self::assertSame($before, file_get_contents($this->directory . '/saved.json'));
        $updated = $store->update('saved', static function (TrainingDeal $deal): void {
            $deal->dealNextRound();
        });
        self::assertSame([2, 2, 2], $updated->view()['hand_counts']);
        self::assertSame($updated->checkpoint(), $store->load('saved')->checkpoint());
        self::assertSame([], glob($this->directory . '/.checkpoint-*'));
    }

    public static function invalidNames(): iterable
    {
        foreach (['', '../outside', '/absolute', '.', 'name.json', 'two words', "name\n", "name\0", 'ім’я', str_repeat('x', 65)] as $name) {
            yield [$name];
        }
    }

    public function testWriteFailureDoesNotLeakPathsOrChangeTheSavedCheckpoint(): void
    {
        $store = new JsonCheckpointStore($this->directory);
        $store->create('saved', self::exercise());
        $before = file_get_contents($this->directory . '/saved.json');
        $reported = [];
        set_error_handler(static function (int $severity, string $message) use (&$reported): bool {
            if ((error_reporting() & $severity) !== 0) {
                $reported[] = $message;
            }

            return true;
        });
        try {
            $store->update('saved', function (TrainingDeal $deal): void {
                $deal->dealNextRound();
                chmod($this->directory, 0500);
            });
            self::fail('Writing to the read-only directory succeeded.');
        } catch (RuntimeException $error) {
            self::assertStringNotContainsString($this->root, $error->getMessage());
        } finally {
            chmod($this->directory, 0700);
            restore_error_handler();
        }
        self::assertSame([], $reported);
        self::assertSame($before, file_get_contents($this->directory . '/saved.json'));
        self::assertSame([], glob($this->directory . '/.checkpoint-*'));
    }

    #[DataProvider('invalidNames')]
    public function testInvalidNamesCannotCreateFiles(string $name): void
    {
        $store = new JsonCheckpointStore($this->directory);
        $this->expectException(InvalidArgumentException::class);
        try {
            $store->create($name, self::exercise());
        } finally {
            self::assertSame(['.', '..'], scandir($this->directory));
        }
    }

    public static function invalidPayloads(): iterable
    {
        yield 'malformed JSON' => ['{"version":'];
        yield 'scalar JSON' => ['null'];
        yield 'empty state' => ['[]'];
        yield 'wrong version' => ['{"version":2,"selected_seat":0,"deal":{}}'];
        yield 'oversized' => [str_repeat(' ', 131073)];
    }

    #[DataProvider('invalidPayloads')]
    public function testCorruptionIsNeverOverwrittenAndOperationIsNotCalled(string $json): void
    {
        $store = new JsonCheckpointStore($this->directory);
        $path = $this->directory . '/broken.json';
        file_put_contents($path, $json);
        chmod($path, 0600);
        $called = false;
        $this->expectException(InvalidArgumentException::class);
        try {
            $store->update('broken', static function (TrainingDeal $deal) use (&$called): void {
                $called = true;
                $deal->finish();
            });
        } finally {
            self::assertFalse($called);
            self::assertSame($json, file_get_contents($path));
        }
    }

    public function testMissingCheckpointIsNotCreatedByLoad(): void
    {
        $store = new JsonCheckpointStore($this->directory);
        $this->expectException(OutOfBoundsException::class);
        try {
            $store->load('missing');
        } finally {
            self::assertFileDoesNotExist($this->directory . '/missing.json');
        }
    }

    public function testAnExistingPublicDirectoryIsRejectedWithoutChangingItsMode(): void
    {
        mkdir($this->directory, 0755);
        chmod($this->directory, 0755);
        $this->expectException(InvalidArgumentException::class);
        try {
            new JsonCheckpointStore($this->directory);
        } finally {
            clearstatcache(true, $this->directory);
            self::assertSame(0755, fileperms($this->directory) & 0777);
        }
    }

    public static function directorySuffixes(): iterable
    {
        yield [''];
        yield ['/'];
    }

    #[DataProvider('directorySuffixes')]
    public function testDirectorySymlinkIsRejected(string $suffix): void
    {
        symlink($this->root, $this->directory);
        $this->expectException(InvalidArgumentException::class);
        new JsonCheckpointStore($this->directory . $suffix);
    }

    public static function unsafePaths(): iterable
    {
        yield 'data symlink' => ['saved.json', true];
        yield 'lock symlink' => ['.saved.lock', true];
        yield 'public data file' => ['saved.json', false];
        yield 'public lock file' => ['.saved.lock', false];
    }

    #[DataProvider('unsafePaths')]
    public function testUnsafeFilesAreRejectedWithoutChangingTheirTargets(string $name, bool $link): void
    {
        $store = new JsonCheckpointStore($this->directory);
        $outside = $this->root . '/outside';
        file_put_contents($outside, 'untouched');
        $path = $this->directory . '/' . $name;
        if ($link) {
            symlink($outside, $path);
        } else {
            file_put_contents($path, 'untouched');
            chmod($path, 0644);
        }
        $this->expectException(InvalidArgumentException::class);
        try {
            $store->load('saved');
        } finally {
            self::assertSame('untouched', file_get_contents($outside));
            self::assertSame('untouched', file_get_contents($path));
        }
    }

    private static function exercise(): TrainingDeal
    {
        return TrainingDeal::start(0, new UniformShuffle(new Randomizer(new Mt19937(42))));
    }

    public static function invalidDirectories(): iterable
    {
        yield [''];
        yield ["bad\0directory"];
    }

    #[DataProvider('invalidDirectories')]
    public function testInvalidDirectoryNamesAreRejected(string $directory): void
    {
        $this->expectException(InvalidArgumentException::class);
        new JsonCheckpointStore($directory);
    }

    public function testCannotCreateStorageBelowARegularFile(): void
    {
        $parent = $this->root . '/regular-file';
        file_put_contents($parent, 'untouched');
        $permissions = fileperms($parent);
        $this->expectException(RuntimeException::class);
        try {
            new JsonCheckpointStore($parent . '/private');
        } finally {
            clearstatcache(true, $parent);
            self::assertSame('untouched', file_get_contents($parent));
            self::assertSame($permissions, fileperms($parent));
        }
    }
}

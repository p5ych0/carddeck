<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Examples;

use P5ych0\CardDeck\Examples\Trainer\ConsoleApplication;
use P5ych0\CardDeck\Examples\Trainer\JsonCheckpointStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsoleApplicationTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/carddeck-console-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        foreach (scandir($this->directory) as $name) {
            if ($name !== '.' && $name !== '..') {
                unlink($this->directory . '/' . $name);
            }
        }
        rmdir($this->directory);
    }

    public static function helpArguments(): iterable
    {
        yield [[]];
        yield [['help']];
        yield [['--help']];
        yield [['-h']];
    }

    #[DataProvider('helpArguments')]
    public function testHelpDoesNotCreateASavedDeal(array $arguments): void
    {
        [$status, $output, $error] = $this->invoke($arguments);
        self::assertSame(0, $status);
        self::assertStringContainsString('new <назва>', $output);
        self::assertSame('', $error);
        self::assertSame([], glob($this->directory . '/*.json'));
    }

    public function testSeparateApplicationInstancesResumeTheSameDealAndExposeOnlyTheView(): void
    {
        $initial = $this->successfulView(['new', 'exercise', '--seat=2']);
        self::assertSame(1, $initial['seat']);
        self::assertSame([], $initial['hand']);
        self::assertSame(30, $initial['stock_count']);
        self::assertSame(2, $initial['talon_count']);

        $round = $this->successfulView(['round', 'exercise']);
        self::assertSame([2, 2, 2], $round['hand_counts']);
        self::assertCount(2, $round['hand']);
        self::assertSame($round, $this->successfulView(['show', 'exercise']));
        self::assertSame(
            ['seat', 'hand', 'hand_counts', 'stock_count', 'talon_count', 'complete'],
            array_keys($round),
        );
        foreach ($round['hand'] as $card) {
            self::assertSame(['code', 'name', 'symbol'], array_keys($card));
        }

        $state = (new JsonCheckpointStore($this->directory))->load('exercise')->checkpoint()['deal'];
        $hiddenIds = [...$state['hands'][0], ...$state['hands'][2], ...$state['talon'], ...$state['deck']['stock']];
        foreach ($hiddenIds as $id) {
            self::assertNotContains($state['deck']['cards'][$id]['code'], array_column($round['hand'], 'code'));
        }

        $finished = $this->successfulView(['finish', 'exercise']);
        self::assertTrue($finished['complete']);
        self::assertSame([10, 10, 10], $finished['hand_counts']);
        self::assertSame(0, $finished['stock_count']);
        self::assertSame($finished, $this->successfulView(['finish', 'exercise']));

        $before = file_get_contents($this->directory . '/exercise.json');
        [$status, $output, $error] = $this->invoke(['round', 'exercise']);
        self::assertSame(1, $status);
        self::assertSame('', $output);
        self::assertStringContainsString('стані роздачі', $error);
        self::assertSame($before, file_get_contents($this->directory . '/exercise.json'));
    }

    public function testDifferentNamesRemainIndependentAndDuplicateCreationCannotOverwrite(): void
    {
        $first = $this->successfulView(['new', 'first']);
        self::assertSame(0, $first['seat']);
        $second = $this->successfulView(['new', 'second', '--seat=3']);
        self::assertSame(2, $second['seat']);
        $this->successfulView(['round', 'first']);
        self::assertSame($second, $this->successfulView(['show', 'second']));

        $before = file_get_contents($this->directory . '/first.json');
        [$status, $output, $error] = $this->invoke(['new', 'first', '--seat=2']);
        self::assertSame(1, $status);
        self::assertSame('', $output);
        self::assertStringContainsString('вже існує', $error);
        self::assertSame($before, file_get_contents($this->directory . '/first.json'));
    }

    public static function invalidArguments(): iterable
    {
        yield 'unknown command' => [['delete', 'exercise']];
        yield 'missing name' => [['new']];
        yield 'zero seat' => [['new', 'exercise', '--seat=0']];
        yield 'unknown seat' => [['new', 'exercise', '--seat=4']];
        yield 'numeric-prefix seat' => [['new', 'exercise', '--seat=1x']];
        yield 'duplicate seat option' => [['new', 'exercise', '--seat=1', '--seat=2']];
        yield 'unsupported option' => [['new', 'exercise', '--seed=42']];
        yield 'option outside creation' => [['show', 'exercise', '--seat=1']];
        yield 'extra round argument' => [['round', 'exercise', 'again']];
        yield 'extra help argument' => [['help', 'new']];
        yield 'path traversal' => [['new', '../escape']];
        yield 'absolute path' => [['new', '/tmp/escape']];
        yield 'empty name' => [['new', '']];
        yield 'leading punctuation' => [['new', '-exercise']];
        yield 'long name' => [['new', str_repeat('x', 65)]];
        yield 'newline' => [['new', "exercise\n"]];
        yield 'not a list' => [[1 => 'new', 2 => 'exercise']];
        yield 'non-string argument' => [['new', 1]];
    }

    #[DataProvider('invalidArguments')]
    public function testInvalidArgumentsAreRejectedBeforeCreatingCheckpointFiles(array $arguments): void
    {
        [$status, $output, $error] = $this->invoke($arguments);
        self::assertSame(2, $status);
        self::assertSame('', $output);
        self::assertStringContainsString('help', $error);
        self::assertSame([], glob($this->directory . '/*.json'));
    }

    public function testMissingAndCorruptFilesFailWithoutPrivateOutputOrChanges(): void
    {
        [$status, $output, $error] = $this->invoke(['show', 'missing']);
        self::assertSame(1, $status);
        self::assertSame('', $output);
        self::assertStringContainsString('не знайдено', $error);

        $this->successfulView(['new', 'damaged']);
        $privateData = '{"secret":"DO_NOT_PRINT_THIS_CHECKPOINT"';
        file_put_contents($this->directory . '/damaged.json', $privateData);
        foreach (['show', 'round', 'finish'] as $command) {
            [$status, $output, $error] = $this->invoke([$command, 'damaged']);
            self::assertSame(1, $status);
            self::assertSame('', $output);
            self::assertStringContainsString('пошкоджене', $error);
            self::assertStringNotContainsString('DO_NOT_PRINT_THIS_CHECKPOINT', $error);
            self::assertStringNotContainsString($this->directory, $error);
            self::assertSame($privateData, file_get_contents($this->directory . '/damaged.json'));
        }
    }

    private function successfulView(array $arguments): array
    {
        [$status, $output, $error] = $this->invoke($arguments);
        self::assertSame(0, $status, $error);
        self::assertSame('', $error);

        return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array{int, string, string} */
    private function invoke(array $arguments): array
    {
        $output = $error = '';
        $application = new ConsoleApplication(new JsonCheckpointStore($this->directory));
        $status = $application->run(
            $arguments,
            static function (string $text) use (&$output): void {
                $output .= $text;
            },
            static function (string $text) use (&$error): void {
                $error .= $text;
            },
        );

        return [$status, $output, $error];
    }
}

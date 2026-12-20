<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Examples\Trainer;

use DomainException;
use InvalidArgumentException;
use JsonException;
use LogicException;
use OutOfBoundsException;
use RuntimeException;

final readonly class ConsoleApplication
{
    private const string HELP = <<<'TEXT'
CardDeck: збережені тренувальні роздачі

  new <назва> [--seat=1|2|3]  Створити нову роздачу; типове місце 1.
  show <назва>              Показати вибрану руку та публічні лічильники.
  round <назва>             Видати наступний раунд і зберегти результат.
  finish <назва>            Завершити роздачу та зберегти результат.
  help                     Показати цю довідку.

Назва: 1-64 латинські літери, цифри, дефіс або підкреслення; перший символ - літера чи цифра.
У JSON поле seat нумерується від 0. Приватний checkpoint не виводиться.
TEXT;

    public function __construct(private JsonCheckpointStore $store)
    {
    }

    /** @param list<string> $arguments Arguments without the executable name. */
    public function run(array $arguments, callable $writeOutput, callable $writeError): int
    {
        try {
            [$command, $name, $seat] = $this->parse($arguments);
        } catch (InvalidArgumentException $error) {
            $writeError($error->getMessage() . "\nСкористайся командою help.\n");

            return 2;
        }

        if ($command === 'help') {
            $writeOutput(self::HELP . "\n");

            return 0;
        }

        try {
            $exercise = $this->execute($command, $name, $seat);
            $writeOutput(json_encode($exercise->view(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n");

            return 0;
        } catch (JsonException | LogicException | RuntimeException $error) {
            $message = match (true) {
                $error instanceof DomainException => 'Роздача з такою назвою вже існує.',
                $error instanceof OutOfBoundsException => 'Збережену роздачу не знайдено.',
                $error instanceof InvalidArgumentException, $error instanceof JsonException
                    => 'Збереження пошкоджене або недоступне для безпечного читання.',
                $error instanceof LogicException => 'Цю операцію не можна виконати в поточному стані роздачі.',
                default => 'Не вдалося прочитати або записати збереження.',
            };
            $writeError($message . "\n");

            return 1;
        }
    }

    private function execute(string $command, string $name, int $seat): TrainingDeal
    {
        return match ($command) {
            'new' => $this->create($name, $seat),
            'show' => $this->store->load($name),
            'round' => $this->store->update($name, static function (TrainingDeal $deal): void {
                $deal->dealNextRound();
            }),
            'finish' => $this->store->update($name, static function (TrainingDeal $deal): void {
                $deal->finish();
            }),
        };
    }

    private function create(string $name, int $seat): TrainingDeal
    {
        $exercise = TrainingDeal::start($seat);
        $this->store->create($name, $exercise);

        return $exercise;
    }

    /** @return array{string, string, int} */
    private function parse(array $arguments): array
    {
        if (!array_is_list($arguments)) {
            throw new InvalidArgumentException('Аргументи мають бути списком.');
        }
        foreach ($arguments as $argument) {
            if (!is_string($argument)) {
                throw new InvalidArgumentException('Аргументи мають бути рядками.');
            }
        }
        if ($arguments === [] || (count($arguments) === 1 && in_array($arguments[0], ['help', '--help', '-h'], true))) {
            return ['help', '', 0];
        }

        $command = $arguments[0];
        if (!in_array($command, ['new', 'show', 'round', 'finish'], true)) {
            throw new InvalidArgumentException('Невідома команда.');
        }
        $count = count($arguments);
        if ($count < 2 || $count > 3 || ($command !== 'new' && $count !== 2)) {
            throw new InvalidArgumentException('Неправильна кількість аргументів.');
        }
        $name = $arguments[1];
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/', $name) !== 1) {
            throw new InvalidArgumentException('Неприпустима назва роздачі.');
        }
        $seat = 0;
        if ($count === 3) {
            if (preg_match('/\A--seat=([123])\z/', $arguments[2], $matches) !== 1) {
                throw new InvalidArgumentException('Вкажи місце як --seat=1, --seat=2 або --seat=3.');
            }
            $seat = (int) $matches[1] - 1;
        }

        return [$command, $name, $seat];
    }
}

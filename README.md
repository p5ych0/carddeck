# CardDeck

[![Tests](https://github.com/p5ych0/carddeck/actions/workflows/ci.yml/badge.svg)](https://github.com/p5ych0/carddeck/actions/workflows/ci.yml)
[![Verified line coverage](https://img.shields.io/badge/verified_line_coverage-97.22%25-brightgreen)](#tests-and-coverage)
[![PHP](https://img.shields.io/badge/PHP-8.5%2B-777BB4)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

A standalone PHP library for card decks, shuffling and resumable deals. CardDeck tracks individual cards across the stock, hands and discard pile, including decks with repeated card values.

- Standard 32-, 36-, 52- and 54-card decks, or custom card sets.
- Immutable card values and stable identities for physical cards, including transfers between decks.
- Multiple packs as one deck, new cards during play, and atomic batch transfers.
- Uniform random shuffling, seeded generators for reproducible tests, and models of manual shuffles.
- Versioned snapshots that resume a deal in the same order.
- A separate [CLI trainer example](examples/trainer/README.md) with private JSON checkpoints.

Game rules, bidding, scoring, user interfaces and authentication belong in applications that consume this package.

## Requirements

| Dependency | Requirement |
| --- | --- |
| PHP | 8.5 or later within the PHP 8 series |
| `ext-ds` | 2.x; the library uses `Ds\Seq` |
| `ext-mbstring` | Enabled |
| Composer | 2.x for installation |

The library does not require a framework, database or serialization extension. The trainer's file store additionally uses JSON and a local filesystem with POSIX permissions, file locking and atomic rename support.

## Installation

Install the current development branch directly from GitHub in your Composer project:

```bash
composer config repositories.carddeck vcs https://github.com/p5ych0/carddeck.git
composer require p5ych0/carddeck:dev-main
```

This installation does not require a Packagist listing. A stable release has not been tagged yet.

## Quick start

Create a deck, shuffle it, draw a hand and move those cards to the discard pile:

```php
<?php

declare(strict_types=1);

use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;

require __DIR__ . '/vendor/autoload.php';

$deck = Deck::from(StandardDeck::cards52());
$deck->shuffle();
$hand = $deck->drawMany(5);

foreach ($hand as $instance) {
    echo $instance->card->code, ': ', $instance->card->name, PHP_EOL;
}

$deck->discard(...$hand);

echo $deck->remaining(), PHP_EOL;        // 47 cards in stock
echo count($deck->discarded()), PHP_EOL; // 5 discarded cards
```

`StandardDeck` provides `cards32()`, `cards36()`, `cards52()` and `cards54()`. The last includes red and black jokers. Suits are spades, hearts, diamonds and clubs; the rank code for ten is `+`, such as `S+` for the ten of spades.

For custom sets, pass an iterable of `Card` values to `Deck::from()`. Each position receives its own `CardInstance`, even when several positions contain the same card value. Its numeric `id` is local to the owning deck. Its opaque `physicalId` identifies that physical copy across transfers and snapshots.

## Custom card sets and board games

The standard factories are optional starting points, not a closed list of supported decks. Combine or filter their arrays, repeat a pack, or provide a completely custom array or generator. A custom set does not need standard suits, ranks or a particular size:

```php
<?php

declare(strict_types=1);

use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;

require __DIR__ . '/vendor/autoload.php';

$extended = Deck::from([...StandardDeck::cards32(), new Card('portal', 'Portal', '🌀')]);
$custom = Deck::from([
    new Card('ore', 'Ore', '⛏'),
    new Card('ore', 'Ore', '⛏'),
    new Card('rest', 'Rest'),
]);

echo count($extended), PHP_EOL; // 33
echo count($custom), PHP_EOL;   // 3, including two independent Ore cards
```

Extending a set uses composition; it does not require subclassing `StandardDeck` or editing the package. `Deck::add()` and `Deal::add()` also create new cards during play. `push()` returns issued cards; it does not create new ones.

For board games, keep a card catalog in your application, keyed by a stable card code:

| Data | Owner |
| --- | --- |
| Card code, display name and optional symbol | Immutable `Card` value |
| Stable identity of one physical copy | `CardInstance::physicalId` |
| Local reference used by a deck, snapshot piles and shuffle strategies | `CardInstance::id` |
| Number of copies, cost, attack, effect or other game properties | Application's card catalog |
| Current hand, stock, talon and discard placement | `Deck` / `Deal` |
| Turn order, resources, targets, per-copy state and victory conditions | Application's game state and rules |

Use a distinct code for each definition with different rules, and repeat that definition to create copies. Codes may be arbitrary non-blank UTF-8 strings; names and non-null symbols must also be non-blank UTF-8. Custom metadata is not an extra field on `Card` and is not included automatically in a deck snapshot. Save your application state and a catalog version or its definitions alongside the deal checkpoint.

See [examples/custom-deck.php](examples/custom-deck.php) for a runnable eight-card catalog with copy counts and effects. It creates two hands, applies an effect during each scripted turn, discards played cards and resumes the deal. It is an integration example; a playable board or terminal game should be a separate application. The normal test runners execute this example.

### Multiple packs and changes during play

`CardSet::combine(...$sets)` joins standard or custom iterables. `CardSet::repeat($cards, $copies)` materializes its input once and repeats its values, so it also supports a one-use generator. Each value becomes a distinct physical card when a deck or deal is created:

```php
<?php

declare(strict_types=1);

use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Cards\CardSet;
use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;

require __DIR__ . '/vendor/autoload.php';

$shoe = Deck::from(CardSet::repeat(StandardDeck::cards52(), 6));
$shoe->shuffle();
$shoe->add([new Card('event', 'Unexpected event')]);

$market = Deck::from([new Card('potion', 'Potion')]);
$offered = $market->stock()[0];
$received = $market->transferTo($shoe, $offered)[0];

echo count($shoe), PHP_EOL;   // 314: 312 initial cards, one new card, one transferred card
echo count($market), PHP_EOL; // 0
echo $received->physicalId === $offered->physicalId ? 'same card' : 'different card';
```

Transfers accept owned cards from stock, in-play or discard and append them to the destination stock in argument order, with the last on top. They preserve `physicalId` and return new destination handles with local IDs; the old source handles are no longer valid. Key application data about a physical copy by `physicalId`, not by its deck-local `id`.

For hands, use `Deal::transferTo($targetDeckOrDeal, $seat, ...$cards)`. `Deal::receiveFrom($sourceDeck, ...$cards)` acquires cards into its stock. These methods keep hands and the underlying deck in sync. See [examples/dynamic-decks.php](examples/dynamic-decks.php) and the [deck lifecycle reference](docs/deck-lifecycle.md) for complete examples, failure behavior and persistence rules.

## Dealing and resuming

This example reserves two cards, deals two rounds, then restores the checkpoint and finishes three hands of ten cards:

```php
<?php

declare(strict_types=1);

use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\UniformShuffle;

require __DIR__ . '/vendor/autoload.php';

$deal = Deal::start(StandardDeck::cards32(), 3, new UniformShuffle());
$deal->reserve(2);
$deal->dealRound(2);
$deal->dealRound(2);

$checkpoint = $deal->snapshot();
$resumed = Deal::restore($checkpoint);

for ($round = 2; $round < 5; ++$round) {
    $resumed->dealRound(2);
}

echo count($resumed->hand(0)), PHP_EOL; // 10
echo count($resumed->hand(1)), PHP_EOL; // 10
echo count($resumed->hand(2)), PHP_EOL; // 10
echo count($resumed->talon()), PHP_EOL; // 2
echo $resumed->remaining(), PHP_EOL;    // 0
```

Seats are zero-based. `dealRound(n)` gives each seat a batch of `n` cards, starting at seat 0. At least one seat and a positive round size are required. `Deal::start()` preserves input order unless a shuffle strategy is supplied. `takeTalon(seat)` moves the reserved cards into a hand, and `discard(seat, ...$cards)` discards cards from that hand. See [examples/deal.php](examples/deal.php) for a complete resume-and-discard scenario.

Both `Deck` and `Deal` expose `snapshot(): array` and `restore(array $state)`. Snapshots contain arrays and scalar data; the library does not choose a storage format. Restoration preserves the current card order, but does not restore a random generator for future shuffles. Use instances from the restored deck or deal when returning cards; instances from the original object are not interchangeable with them.

**Keep snapshots private.** They contain every hand and the order of future cards. Do not send them to players or include them in public logs. Applications must authorize access and expose only the card values visible to the current player. Physical IDs can reveal card identities.

## Reproducible shuffles

The default `shuffle()` uses `UniformShuffle` with PHP's default `Randomizer`. Supply a separate seeded generator for repeatable simulations and tests:

```php
<?php

declare(strict_types=1);

use P5ych0\CardDeck\Cards\StandardDeck;
use P5ych0\CardDeck\Deck;
use P5ych0\CardDeck\Shufflers\UniformShuffle;
use Random\Engine\Mt19937;
use Random\Randomizer;

require __DIR__ . '/vendor/autoload.php';

$deck = Deck::from(StandardDeck::cards52());
$deck->shuffle(new UniformShuffle(new Randomizer(new Mt19937(42))));

foreach ($deck->drawMany(5) as $instance) {
    echo $instance->card->code, PHP_EOL;
}
```

Seeded generators are for repeatability, not secret game randomness. `Knuth`, `Riffle`, `Hindu` and `Overhand` are also available. The last three model manual shuffling and do not guarantee a uniform distribution. Custom strategies implement [ShuffleStrategy](src/Shufflers/ShuffleStrategy.php) and must preserve exactly the local IDs supplied to them.

### Custom strategies and a different shuffle for each deal

Implement `ShuffleStrategy` in your application and pass it to the deal being created. Strategies receive a list of deck-local integer IDs and must return a list containing each of those IDs exactly once. IDs may have gaps after transfers. This deterministic reversal demonstrates the contract; it is not a random shuffle:

```php
<?php

declare(strict_types=1);

use P5ych0\CardDeck\Cards\Card;
use P5ych0\CardDeck\Game\Deal;
use P5ych0\CardDeck\Shufflers\ShuffleStrategy;
use P5ych0\CardDeck\Shufflers\UniformShuffle;

require __DIR__ . '/vendor/autoload.php';

$cards = [new Card('A', 'Alpha'), new Card('B', 'Beta'), new Card('C', 'Gamma'), new Card('D', 'Delta')];
$reverse = new class implements ShuffleStrategy {
    public function shuffle(array $cards): array
    {
        return array_reverse($cards);
    }
};

$first = Deal::start($cards, 2, $reverse);
$second = Deal::start($cards, 2, new UniformShuffle());
$first->dealRound(1);
$second->dealRound(1);

echo $first->hand(0)[0]->card->code, PHP_EOL; // A
echo $second->remaining(), PHP_EOL;          // 2
```

Each `Deal::start()` independently selects its strategy and applies it once before any cards are dealt. Omitting the strategy preserves the supplied order; a previous deal's strategy is never reused implicitly. Dealing another round does not reshuffle the stock. An existing `Deck` can use a different strategy on every `shuffle($strategy)` call; only the remaining stock is shuffled, not issued or discarded cards. If a strategy owns mutable state such as a seeded generator, create a new instance when you need an independent random sequence.

## Deck operations

The end of the input list is the top of the deck.

| Operation | Behavior |
| --- | --- |
| `draw()` / `drawMany(n)` | Draw from the top; a batch preserves sequential draw order. |
| `pullAt(depth)` | Draw at a depth; zero is the top card. |
| `push(...$cards)` | Return in-play cards to the top; the last argument is drawn first. |
| `discard(...$cards)` | Move in-play cards to the discard pile. |
| `burn(n)` | Move top cards directly to the discard pile. |
| `cutAt(n)` | Move the top `n` cards to the bottom. |
| `recycleDiscards()` | Put the discard pile below the remaining stock. |
| `stock()` | Inspect stock handles in bottom-to-top order without drawing them. |
| `add($cards)` | Create new physical cards on top of the stock; return their handles. |
| `transferTo($target, ...$cards)` | Move existing physical cards into another deck's stock. |
| `restoreInitial()` | Reset currently owned cards to registration order and invalidate old handles. Added cards remain; transferred-out cards do not return. |

Drawn cards remain in `inPlay()` until returned or discarded. Returning a card twice, returning a card from another deck, or using a fabricated instance raises `DomainException`. Batch returns are validated before changing state. Zero-card draws and burns are valid; negative counts raise `InvalidArgumentException`, and insufficient stock raises `UnderflowException`.

## Tests and coverage

Run all checks from a clone of this repository:

```bash
bash scripts/check.sh
bash scripts/coverage.sh
```

These commands require Bash, Docker Compose, access to the Docker daemon and network access for images and Composer dependencies. No host PHP installation is needed. The source is mounted read-only, and dependencies are installed in a temporary container using the host UID/GID as a non-root user.

The default image is `p5ych0/php-cli:8.5.11-zts-alpine-20260930`; `PHP_IMAGE` can select another compatible image. The coverage script builds a separate image with PCOV 1.0.12. On a compatible local PHP installation, `composer install` followed by `composer check` runs the same PHP checks.

The suite covers custom and repeated card sets, per-deal strategies, mid-game additions, atomic transfers, stable identities, cross-deck invariants, shuffle permutations, snapshot validation, deterministic continuation, separate-process persistence and concurrent updates. Checks also include PHP syntax, explicit types, imports, strict comparisons, rule-checker regression fixtures and independent Composer consumer examples.

In source files, tests, examples and scripts, the checker limits PHP files to 300 lines and each function, method, closure or arrow function to 40 lines, counting both the declaration and the final line.

Recorded verification on 2026-12-17, with PHP 8.5.11, Ds 2.0.0 and PHPUnit 13.5.4:

| Metric | Result |
| --- | --- |
| PHPUnit tests | 289 passing |
| Assertions | 6,913 |
| Coding-rule violations | 0 across 54 PHP files |
| Line coverage | 97.22% (561/577) |
| Fully covered methods | 91.81% (101/110) |
| Fully covered classes | 75.00% (15/20) |

The coverage badge and table record this verification; the test badge reflects the live CI status. Coverage includes `src/` and `examples/trainer/src/`. PCOV measures line coverage, not branch or path coverage.

[GitHub Actions](https://github.com/p5ych0/carddeck/actions/workflows/ci.yml) runs the same checks on pushes, pull requests and manual runs. Each run publishes a test and coverage summary and a `carddeck-coverage` artifact with HTML, Clover, JUnit and text reports. Locally, reports are written to `coverage/run-*/`; open the run's `html/index.html` for details. Artifacts are retained for 14 days.

## Trainer example

The [trainer](examples/trainer/README.md) is an independent Composer consumer using a local path repository. It demonstrates three hands of ten cards, a two-card talon, a player-visible view and private JSON persistence:

```bash
bash scripts/trainer.sh new exercise --seat=2
bash scripts/trainer.sh round exercise
bash scripts/trainer.sh show exercise
bash scripts/trainer.sh finish exercise
```

Each command can run in a separate container. The example does not implement gameplay or network authorization. Interactive trainers and terminal games should live in separate applications that depend on CardDeck.

## License

[MIT](LICENSE).

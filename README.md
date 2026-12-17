# CardDeck

[![Tests](https://github.com/p5ych0/carddeck/actions/workflows/ci.yml/badge.svg)](https://github.com/p5ych0/carddeck/actions/workflows/ci.yml)
[![Verified line coverage](https://img.shields.io/badge/verified_line_coverage-96.49%25-brightgreen)](#tests-and-coverage)
[![PHP](https://img.shields.io/badge/PHP-8.5%2B-777BB4)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

A standalone PHP library for card decks, shuffling and resumable deals. CardDeck tracks individual cards across the stock, hands and discard pile, including decks with repeated card values.

- Standard 32-, 36-, 52- and 54-card decks, or custom card sets.
- Immutable card values and separate identities for physical cards.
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

For custom sets, pass an iterable of `Card` values to `Deck::from()`. Each position receives its own `CardInstance`, even when several positions contain the same card value. An instance's ID is unique within its deck, not globally.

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

Seeded generators are for repeatability, not secret game randomness. `Knuth`, `Riffle`, `Hindu` and `Overhand` are also available. The last three model manual shuffling and do not guarantee a uniform distribution. Custom strategies implement [ShuffleStrategy](src/Shufflers/ShuffleStrategy.php) and must preserve exactly the IDs supplied to them.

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
| `restoreInitial()` | Reset to the initial set and order, invalidating previously issued instances. |

Drawn cards remain in `inPlay()` until returned or discarded. Returning a card twice, returning a card from another deck, or using a fabricated instance raises `DomainException`. Batch returns are validated before changing state. Zero-card draws and burns are valid; negative counts raise `InvalidArgumentException`, and insufficient stock raises `UnderflowException`.

## Tests and coverage

Run all checks from a clone of this repository:

```bash
bash scripts/check.sh
bash scripts/coverage.sh
```

These commands require Bash, Docker Compose, access to the Docker daemon and network access for images and Composer dependencies. No host PHP installation is needed. The source is mounted read-only, and dependencies are installed in a temporary container using the host UID/GID as a non-root user.

The default image is `p5ych0/php-cli:8.5.11-zts-alpine-20260930`; `PHP_IMAGE` can select another compatible image. The coverage script builds a separate image with PCOV 1.0.12. On a compatible local PHP installation, `composer install` followed by `composer check` runs the same PHP checks.

The suite covers card identities, deck invariants, invalid operations without partial updates, shuffle permutations, snapshot validation, deterministic continuation, separate-process persistence and concurrent updates. Checks also include PHP syntax, explicit types, imports, strict comparisons, a 300-line PHP file limit, rule-checker regression fixtures and independent Composer consumer examples.

Verified baseline on 2026-12-17, with PHP 8.5.11, Ds 2.0.0 and PHPUnit 13.5.4, at [38e6489](https://github.com/p5ych0/carddeck/commit/38e6489c1b0e789be6b8e78d7d4ee147954fb8b4):

| Metric | Result |
| --- | --- |
| PHPUnit tests | 224 passing |
| Assertions | 3,125 |
| Coding-rule violations | 0 across 43 PHP files |
| Line coverage | 96.49% (440/456) |
| Fully covered methods | 89.77% (79/88) |
| Fully covered classes | 72.22% (13/18) |

The coverage badge and table record this baseline; the test badge reflects the live CI status. Coverage includes `src/` and `examples/trainer/src/`. PCOV measures line coverage, not branch or path coverage.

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

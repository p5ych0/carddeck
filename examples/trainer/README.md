# Resumable trainer example

An independent Composer consumer of CardDeck using a local path repository. It demonstrates three hands of ten cards, a two-card talon and checkpoints that survive separate process runs.

`TrainingDeal` reserves two cards first, then deals five rounds of two cards per seat. `dealNextRound()` performs one round; `finish()` completes the deal. Internal seats are numbered from 0 to 2. The example does not implement bidding, playing tricks or scoring.

`run.php` uses a seeded generator to demonstrate identical continuation after restoring an in-memory checkpoint. The CLI creates a fresh random deal and persists its checkpoint as JSON. Checkpoints contain neither the seed nor the generator state.

JSON is a choice made by this example, not by the library API. Interactive trainers and real games belong in separate projects that consume `p5ych0/carddeck`.

## Run with Docker Compose

From the repository root:

```bash
bash scripts/trainer.sh new exercise --seat=2
bash scripts/trainer.sh round exercise
bash scripts/trainer.sh show exercise
bash scripts/trainer.sh finish exercise
```

Each command starts a separate container. `round` deals one round, `show` reads the current state, and `finish` completes the remaining rounds. Creating an existing session fails without overwriting it.

Session names must contain 1-64 ASCII letters, digits, hyphens or underscores and start with a letter or digit. The `--seat` option accepts 1, 2 or 3; the `seat` field in JSON output remains zero-based.

The default state directory is `examples/trainer/.state/`. To use another dedicated directory, set `CARDDECK_STATE_DIR` to an absolute path with an existing parent. The wrapper creates a new directory with mode 0700 and mounts it read-write. Source code is mounted read-only, and dependencies are installed inside the temporary container.

## Run with local PHP

Requirements: PHP 8.5, Ds 2.x, mbstring, JSON and Composer. From this example's directory:

```bash
composer install
composer run demo
composer run console -- new exercise --seat=2
composer run console -- round exercise
composer run console -- show exercise
composer run console -- finish exercise
```

Exit codes: 0 for success, 2 for invalid arguments, and 1 for a state or storage error. The current demonstration CLI messages are in Ukrainian; session output uses language-independent JSON field names and card codes.

## Player-visible output

`view()` returns only the selected hand's card values, its seat number, hand counts, stock and talon counts, and completion status. It excludes physical IDs, other hands, talon values and the future stock order.

Seat selection is trusted local configuration, not authorization. A network application must associate each authenticated player with an allowed seat and expose only that player's view. Do not give clients a `TrainingDeal` object, a checkpoint or unrestricted control over seat selection.

## Private checkpoints

The state directory contains every hand, the talon and the future card order. Do not publish it or share it with players. The default directory is excluded from Git and temporary test copies. The directory must have mode 0700; JSON and lock files use mode 0600. Existing directory permissions are never changed automatically.

The store requires a local filesystem with POSIX permissions, file locks and atomic rename support. `JsonCheckpointStore` validates structure through `TrainingDeal::restore()`, limits each file to 128 KiB and does not deserialize arbitrary PHP objects. Updates hold a lock and replace the JSON file atomically, so cooperating processes do not lose rounds. Failed operations and malformed JSON leave the previous checkpoint unchanged. Lock files intentionally remain in the directory.

This is a store for one trusted local user, not a multi-user service. Authentication and authorization belong to the consuming application.

## Verification

The root `scripts/check.sh` and `scripts/coverage.sh` runners install this example independently and verify creating, resuming and completing a session in separate PHP processes. PHPUnit tests in [tests/Examples](../../tests/Examples) also cover invalid input, privacy, file permissions, duplicate creation, concurrent updates and wrapper path validation.

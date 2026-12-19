# CardDeck

## Engineering rules

- Inspect the working tree first. Preserve unrelated work and stay within the
  requested repositories. Reuse existing contracts and cohesive implementations.
  Validate input at the boundary. Keep adapters, business rules, persistence
  and serialization separate. Remove dead code and unused imports from changes.
  Name domain constants. Explain non-obvious constraints in comments.
  Never swallow errors.
- Use PSR-12, `declare(strict_types=1)`, typed parameters, returns and properties,
  strict comparisons and explicit `use` imports, including exceptions and attributes.
  Mark scalar secrets with `#[SensitiveParameter]` on contracts and implementations.
  Keep credentials and private state out of logs, examples and test artifacts.
- Limit each PHP file to 300 physical lines and each function, method or closure
  to 40, including declaration and closing lines. Include tests and scripts.
  Never pack statements, split code into arbitrary fragments, raise limits or
  suppress findings. Recheck after formatting. Extend the mutation tests in
  `scripts/check-rules.php` when changing a rule in `scripts/rules.php`.
- Use instance services with explicit dependencies for mutable work. Static
  helpers may perform pure calculations or construct values. No mutable static
  properties, function-local statics, globals or mutable state shared across
  requests, jobs, sessions or Swoole coroutines.
- Write repository documentation, reports and examples in English. Preserve
  versions. Do not add migrations or compatibility paths for old snapshots.

## Cards, deals and shuffles

- Keep the library independent of game engines, funding, lobby rules and
  frameworks. Table-level policy belongs to the consumer. Keep trainer state
  and CLI concerns outside the library.
- Preserve immutable card values and physical identity across transfers. Local
  IDs may have gaps. A shuffle strategy must return each supplied ID exactly
  once. Reject invalid output without partial mutation. Shuffle only the stock.
- Preserve the default uniform deck shuffle. Starting a deal without a strategy
  preserves order. Apply a supplied strategy once per deal. Isolate mutable
  random generators and use seeded streams only for reproducible tests or
  simulations. Keep manual shuffles distinct from uniform sampling.
- For Hindu, preserve the order within each packet. Test the uncut permutation
  independently of an optional caller cut. Check empty and short stocks,
  non-contiguous IDs and multiple passes. Compare the same input and settings
  with and without a cut when evaluating distribution changes.
- Test card conservation across stock, hands, talon, discards and transfers.
  Restore order and ownership using the restored instances. Reject stale or
  foreign instances. Deck and deal snapshots do not save future random streams.
- Check the 40-line function budget during review. The current rule checker
  enforces file length but does not enforce this function limit.

## Verification and publication

- Reproduce defects before fixing them. Check the test expectation against the
  contract. Cover valid, invalid and boundary cases in PHPUnit. Show that the
  regression fails before the fix and passes afterwards. Never delete, skip or
  weaken tests to obtain a passing result.
- Use Docker Compose for PHP, Composer, examples and tests. Use the repository's
  configured `p5ych0/php-cli` image and its PCOV derivative for coverage.
  From this directory run `bash scripts/check.sh` for the regular suite
  and `bash scripts/coverage.sh` for the full pre-publication check including
  lint, rules, rule mutations, PHPUnit and PCOV. The suite includes examples
  and the trainer demo.
- For performance changes compare equivalent results on the same data, image
  and workload before and after. Record sample sizes, timings and peak memory.
- Keep package tests runnable from an independent checkout. For cross-package
  behavior, run the PostgreSQL suite and demo in `gameLobby/integration` and
  HTTP restart checks in `gameOctane` in the suite workspace. Follow each
  directory's instructions and record the source revisions.
- Report the tested revision or local changes, commands, test and assertion counts,
  failures, skips, PCOV line coverage and any unverified conditions. Distinguish
  line coverage from branch coverage and local checks from deployment evidence.
- Review the full diff independently against the original requirements before
  delivery. Search for the same defect in related paths, verify fixes and repeat
  affected checks after changes. Use a separate reviewer when authorized.
- Check the working tree again. Commit only work within scope. Push only on
  explicit user instruction. Authorization to publish code does not authorize
  version changes, tags or releases. After pushing, verify the remote commit
  and CI results for that exact revision.

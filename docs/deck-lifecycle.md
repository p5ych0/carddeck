# Card identity and changing decks

## Build a multi-pack deck

`CardSet::repeat($cards, $copies)` accepts a positive number of copies and reads its iterable once. `CardSet::combine(...$sets)` joins different sets in the supplied order. Both return card values suitable for `Deck::from()` or `Deal::start()`.

Repeating a `Card` value creates independent physical copies when the deck is constructed. Reusing a value object is safe because it is immutable. Combining definitions does not move cards out of existing decks; use a transfer for that.

## Values, physical identities and handles

| Property | Meaning |
| --- | --- |
| `Card::code` | Application-defined card type, used to find rules in a catalog. |
| `CardInstance::physicalId` | Opaque, stable 32-character hexadecimal identity for one physical copy. |
| `CardInstance::id` | Integer allocated by the current owning deck, used in its piles and shuffle strategies. |
| The `CardInstance` object itself | Handle accepted by the current owner; fabricated, stale and foreign handles are rejected. |

Independent copies receive different physical identities, even if their values are identical. A transfer preserves the physical identity but creates a destination handle with a destination-local ID. Use the returned handle for subsequent operations. A snapshot restore also produces new handles while preserving identities and local IDs.

Keep physical identities and snapshots private. They are internal tracking data, not a player-visible representation. Continue using the trainer's `view()` pattern for player responses.

## Add new cards

`Deck::add(iterable $cards): array` and `Deal::add(iterable $cards): array` create physical cards and append them to the stock. They return new handles in input order. The last added card is at the top. Adding does not shuffle or deal cards automatically, and it does not disturb existing hands, in-play cards or discards.

The whole iterable is validated before any addition becomes visible. An invalid item, a throwing generator or local ID exhaustion leaves state unchanged. Reentrant mutations from an input generator are rejected. An empty addition is a no-op.

## Transfer existing cards

| API | Source | Destination |
| --- | --- | --- |
| `Deck::transferTo(Deck $target, CardInstance ...$cards)` | Any of the source deck's stock, in-play or discarded cards | Target stock |
| `Deal::transferTo(Deck\|Deal $target, int $seat, CardInstance ...$cards)` | Cards belonging to the selected hand | Target stock |
| `Deal::receiveFrom(Deck $source, CardInstance ...$cards)` | Any owned source-deck cards | This deal's stock |

All methods return the destination handles in argument order. The last transferred card is on top. Unmoved source cards retain their order and local IDs. A hand transfer removes the cards from that hand only after the destination accepts the entire batch. To move talon cards, first take the talon into an appropriate hand.

Duplicate, foreign or stale handles, transfers to the same deck, local ID exhaustion and duplicate physical identities in the destination are rejected without partially moving a batch. Unshuffled cards can be selected through `stock()`, discarded cards through `discarded()`, and issued cards through `inPlay()`.

Invalid definitions or snapshots raise `InvalidArgumentException`; ownership and identity conflicts raise `DomainException`. Exhausted local IDs raise `OverflowException`, and reentrant mutations raise `LogicException`.

Transfers are atomic within the PHP operation. If the game persists several decks or deals, save all affected snapshots and application state in one transaction or one coherent session checkpoint. The library does not coordinate separate files, databases or processes.

## Reset and restore

`restoreInitial()` returns all cards currently owned by a deck to its stock in registration order, empties in-play and discard, and invalidates old handles. It keeps physical identities. Added cards are retained; cards moved to another deck are not recreated. Local IDs are never reused within a deck's lifetime.

Deck snapshot version 2 stores card definitions, physical identities, the next local ID and the three pile partitions. After transfers, definition maps can have gaps in their integer keys; do not renumber them or assume they encode a dense JSON list. The shuffle input is still an ordered list of integers, possibly with gaps.

Version 1 deck snapshots remain readable. Their first restoration assigns physical identities, which persist in subsequent version 2 snapshots. Deal and trainer envelope formats remain unchanged.

Restoring the same snapshot twice creates two views of the same logical physical cards, not two independent packs. Do not treat both branches as different decks in one game. A transfer into a deck that already contains the same physical identity is rejected.

Application properties such as card effects, durability, ownership rules, resources and turns remain in application data. Save a catalog version or definitions together with the session. See [the runnable dynamic-deck example](../examples/dynamic-decks.php) for a multi-pack deal, a mid-game addition, acquiring a market card and moving it from a hand to another pile.

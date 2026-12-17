<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\State;

use InvalidArgumentException;

/** @internal */
final class Snapshot
{
    public const int VERSION = 1;
    public const int DECK_VERSION = 2;

    public static function requireFields(array $data, string ...$fields): void
    {
        self::requireVersionedFields($data, self::VERSION, ...$fields);
    }

    public static function requireVersionedFields(array $data, int $version, string ...$fields): void
    {
        if (
            ($data['version'] ?? null) !== $version
            || count($data) !== count($fields) + 1
            || array_diff($fields, array_keys($data)) !== []
        ) {
            throw new InvalidArgumentException('Invalid snapshot fields or unsupported version.');
        }
    }

    public static function requireList(mixed $items): array
    {
        if (!is_array($items) || !array_is_list($items)) {
            throw new InvalidArgumentException('Snapshot requires an ordered list.');
        }

        return $items;
    }

    /** @param list<int> $expected */
    public static function isPermutation(array $expected, array $actual): bool
    {
        if (!array_is_list($actual) || count($expected) !== count($actual)) {
            return false;
        }

        $pending = array_fill_keys($expected, true);
        foreach ($actual as $id) {
            if (!is_int($id) || !isset($pending[$id])) {
                return false;
            }
            unset($pending[$id]);
        }

        return $pending === [];
    }

    public static function requirePartition(array $expected, mixed ...$piles): void
    {
        $ids = [];
        foreach ($piles as $pile) {
            foreach (self::requireList($pile) as $id) {
                $ids[] = $id;
            }
        }

        if (!self::isPermutation($expected, $ids)) {
            throw new InvalidArgumentException('Each card ID must appear exactly once.');
        }
    }
}

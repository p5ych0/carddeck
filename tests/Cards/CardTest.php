<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Tests\Cards;

use InvalidArgumentException;
use P5ych0\CardDeck\Cards\Card;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CardTest extends TestCase
{
    public function testCardRoundTripKeepsZeroCodeAndUtf8Name(): void
    {
        $card = new Card('0', 'Вогонь', '🔥');
        self::assertSame(['code' => '0', 'name' => 'Вогонь', 'symbol' => '🔥'], $card->toArray());
        $copy = Card::fromArray(array_reverse($card->toArray()));
        self::assertSame($card->toArray(), $copy->toArray());
    }

    public function testMissingSymbolOnConstructionExportsExplicitNull(): void
    {
        $card = new Card('spark', '0');
        self::assertSame(['code' => 'spark', 'name' => '0', 'symbol' => null], $card->toArray());
        self::assertNull(Card::fromArray($card->toArray())->symbol);
    }

    #[DataProvider('invalidTexts')]
    public function testRejectsInvalidCardText(string $code, string $name, ?string $symbol): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Card($code, $name, $symbol);
    }

    public static function invalidTexts(): iterable
    {
        yield 'blank code' => ['', 'Ace', null];
        yield 'whitespace code' => [" \t", 'Ace', null];
        yield 'blank name' => ['SA', '', null];
        yield 'blank symbol' => ['SA', 'Ace', ''];
        yield 'malformed code' => [chr(255), 'Ace', null];
        yield 'malformed name' => ['SA', 'Ace' . chr(255), null];
        yield 'malformed symbol' => ['SA', 'Ace', chr(255)];
    }

    /** @param array<array-key, mixed> $data */
    #[DataProvider('invalidPayloads')]
    public function testRejectsMalformedPayloads(array $data): void
    {
        $this->expectException(InvalidArgumentException::class);
        Card::fromArray($data);
    }

    public static function invalidPayloads(): iterable
    {
        $card = ['code' => 'SA', 'name' => 'Ace', 'symbol' => '🂡'];

        yield 'missing symbol' => [['code' => 'SA', 'name' => 'Ace']];
        yield 'unknown field' => [$card + ['id' => 1]];
        yield 'unknown key replaces name' => [['code' => 'SA', 'rank' => 'A', 'symbol' => null]];
        yield 'numeric code' => [['code' => 0] + $card];
        yield 'null name' => [['name' => null] + $card];
        yield 'array symbol' => [['symbol' => []] + $card];
        yield 'blank code' => [['code' => ''] + $card];
    }
}

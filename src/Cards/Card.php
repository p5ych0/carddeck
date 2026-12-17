<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Cards;

use InvalidArgumentException;

final readonly class Card
{
    public function __construct(
        public string $code,
        public string $name,
        public ?string $symbol = null,
    ) {
        self::validateText($code);
        self::validateText($name);

        if ($symbol !== null) {
            self::validateText($symbol);
        }
    }

    /** @return array{code: string, name: string, symbol: ?string} */
    public function toArray(): array
    {
        return ['code' => $this->code, 'name' => $this->name, 'symbol' => $this->symbol];
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        if (
            count($data) !== 3
            || !is_string($data['code'] ?? null)
            || !is_string($data['name'] ?? null)
            || !array_key_exists('symbol', $data)
            || ($data['symbol'] !== null && !is_string($data['symbol']))
        ) {
            throw new InvalidArgumentException('Invalid card data.');
        }

        return new self($data['code'], $data['name'], $data['symbol']);
    }

    private static function validateText(string $text): void
    {
        if (!mb_check_encoding($text, 'UTF-8') || mb_trim($text, null, 'UTF-8') === '') {
            throw new InvalidArgumentException('Card fields must be non-blank UTF-8 strings.');
        }
    }
}

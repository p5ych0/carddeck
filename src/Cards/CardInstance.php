<?php

declare(strict_types=1);

namespace P5ych0\CardDeck\Cards;

use InvalidArgumentException;

final readonly class CardInstance
{
    public string $physicalId;

    public function __construct(
        public int $id,
        public Card $card,
        ?string $physicalId = null,
    ) {
        $physicalId ??= bin2hex(random_bytes(16));
        if (preg_match('/\A[0-9a-f]{32}\z/', $physicalId) !== 1) {
            throw new InvalidArgumentException('Invalid physical card identity.');
        }
        $this->physicalId = $physicalId;
    }
}

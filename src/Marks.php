<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;

/**
 * What the member did with a question.
 */
final class Marks implements JsonSerializable
{
    /**
     * @param bool $sameQuestion «I have the same question» (Client::toggleSame)
     * @param bool $follows      the member follows it (Client::toggleFollow)
     */
    public function __construct(
        public readonly bool $sameQuestion = false,
        public readonly bool $follows = false,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Marks');

        return new self(sameQuestion: $f->bool('same_question'), follows: $f->bool('follows'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['same_question' => $this->sameQuestion, 'follows' => $this->follows];
    }
}

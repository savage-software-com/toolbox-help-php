<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;

/**
 * What the visitor may do with a question: show only those buttons.
 */
final class Can implements JsonSerializable
{
    /**
     * @param bool $answer answer it (Client::answer)
     * @param bool $accept mark an answer as the answer: the asker (Client::accept)
     * @param bool $mark   the marks: same question, follow, helpful, report
     */
    public function __construct(
        public readonly bool $answer = false,
        public readonly bool $accept = false,
        public readonly bool $mark = false,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Can');

        return new self(answer: $f->bool('answer'), accept: $f->bool('accept'), mark: $f->bool('mark'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['answer' => $this->answer, 'accept' => $this->accept, 'mark' => $this->mark];
    }
}

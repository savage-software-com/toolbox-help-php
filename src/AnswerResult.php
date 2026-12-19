<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;
use SavageSoftware\Help\Internal\Json;

/**
 * A new answer (Client::answer): the contract's NewAnswerResult.
 */
final class AnswerResult implements JsonSerializable
{
    /**
     * @param string            $id        the answer's id
     * @param DateTimeImmutable $createdAt in UTC
     */
    public function __construct(
        public readonly string $id,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'NewAnswerResult');

        return new self(id: $f->string('id'), createdAt: $f->time('created_at'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'created_at' => Json::time($this->createdAt)];
    }
}

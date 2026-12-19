<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;
use SavageSoftware\Help\Internal\Json;

/**
 * An answer to a question (Question::$replies).
 */
final class Answer implements JsonSerializable
{
    /**
     * @param string            $author      the name the one who answered goes by
     * @param bool              $byTeam      an answer of the team
     * @param string            $body        Markdown
     * @param string            $html        safe HTML Help wrote from the Markdown
     * @param bool              $accepted    the asker marked it as the answer
     * @param int               $helpful     how many marked it as helpful
     * @param bool              $mine        the member's own answer
     * @param bool              $helpfulByMe the member marked it as helpful
     * @param DateTimeImmutable $createdAt   in UTC
     */
    public function __construct(
        public readonly string $id,
        public readonly string $author,
        public readonly bool $byTeam,
        public readonly string $body,
        public readonly string $html,
        public readonly bool $accepted,
        public readonly int $helpful,
        public readonly bool $mine,
        public readonly bool $helpfulByMe,
        public readonly DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Answer');

        return new self(
            id: $f->string('id'),
            author: $f->string('author'),
            byTeam: $f->bool('by_team'),
            body: $f->string('body'),
            html: $f->string('html'),
            accepted: $f->bool('accepted'),
            helpful: $f->int('helpful'),
            mine: $f->bool('mine'),
            helpfulByMe: $f->bool('helpful_by_me'),
            createdAt: $f->time('created_at'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'author' => $this->author,
            'by_team' => $this->byTeam,
            'body' => $this->body,
            'html' => $this->html,
            'accepted' => $this->accepted,
            'helpful' => $this->helpful,
            'mine' => $this->mine,
            'helpful_by_me' => $this->helpfulByMe,
            'created_at' => Json::time($this->createdAt),
        ];
    }
}

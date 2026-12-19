<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;

/**
 * A question with its answers (Client::question): what QuestionSummary
 * has, and its text, images, answers, the member's marks and what the
 * visitor may do.
 */
final class Question implements JsonSerializable
{
    /**
     * The fields of QuestionSummary are as there; see there.
     *
     * @param list<Tag>      $tags
     * @param string         $body    Markdown, with images as ![name](image:id)
     * @param string         $html    safe HTML, with the images at signed addresses of the API
     * @param list<ImageRef> $images  the images of the text
     * @param list<Answer>   $replies the answers, the accepted one first
     * @param Marks          $marks   what the member did with it
     * @param Can            $can     what the visitor may do with it
     */
    public function __construct(
        public readonly int $number,
        public readonly string $ref,
        public readonly string $title,
        public readonly string $excerpt,
        public readonly string $language,
        public readonly ?Label $category,
        public readonly array $tags,
        public readonly string $author,
        public readonly bool $byTeam,
        public readonly bool $public,
        public readonly bool $pinned,
        public readonly bool $solved,
        public readonly int $answers,
        public readonly int $sameQuestion,
        public readonly int $views,
        public readonly bool $mine,
        public readonly bool $indexable,
        public readonly DateTimeImmutable $createdAt,
        public readonly DateTimeImmutable $activityAt,
        public readonly string $body,
        public readonly string $html,
        public readonly array $images,
        public readonly array $replies,
        public readonly Marks $marks,
        public readonly Can $can,
        public readonly string $url = '',
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $s = QuestionSummary::fromArray($data, 'Question');
        $f = Fields::of($data, 'Question');

        return self::of(
            $s,
            body: $f->string('body'),
            html: $f->string('html'),
            images: array_map(ImageRef::fromArray(...), $f->objects('images')),
            replies: array_map(Answer::fromArray(...), $f->objects('replies')),
            marks: Marks::fromArray($f->object('marks')),
            can: Can::fromArray($f->object('can')),
        );
    }

    /**
     * The question of $summary, with its text and answers.
     *
     * @param list<ImageRef> $images
     * @param list<Answer>   $replies
     */
    public static function of(QuestionSummary $summary, string $body, string $html, array $images, array $replies, Marks $marks, Can $can): self
    {
        $s = $summary;

        return new self(
            $s->number, $s->ref, $s->title, $s->excerpt, $s->language, $s->category, $s->tags, $s->author, $s->byTeam,
            $s->public, $s->pinned, $s->solved, $s->answers, $s->sameQuestion, $s->views, $s->mine, $s->indexable,
            $s->createdAt, $s->activityAt, $body, $html, $images, $replies, $marks, $can, $s->url,
        );
    }

    /**
     * The question as a list has it.
     */
    public function summary(): QuestionSummary
    {
        return new QuestionSummary(
            $this->number, $this->ref, $this->title, $this->excerpt, $this->language, $this->category, $this->tags,
            $this->author, $this->byTeam, $this->public, $this->pinned, $this->solved, $this->answers,
            $this->sameQuestion, $this->views, $this->mine, $this->indexable, $this->createdAt, $this->activityAt,
            $this->url,
        );
    }

    /**
     * The answer with $id, or null.
     */
    public function reply(string $id): ?Answer
    {
        foreach ($this->replies as $answer) {
            if ($answer->id === $id) {
                return $answer;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->summary()->jsonSerialize() + [
            'body' => $this->body,
            'html' => $this->html,
            'images' => $this->images,
            'replies' => $this->replies,
            'marks' => $this->marks,
            'can' => $this->can,
        ];
    }
}

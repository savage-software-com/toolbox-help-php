<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;
use SavageSoftware\Help\Internal\Json;

/**
 * A question in a list (Client::questions), and a question just asked
 * (Client::ask).
 */
final class QuestionSummary implements JsonSerializable
{
    /**
     * @param int               $number       for Client::question and the other calls of the question
     * @param string            $ref          the number and the title, for an address: 12-how-do-i-…
     * @param string            $excerpt      the start of the text without Markdown
     * @param string            $language     the language it was asked in: a Language constant
     * @param Label|null        $category     null for none
     * @param list<Tag>         $tags
     * @param string            $author       the name the asker goes by
     * @param bool              $byTeam       asked by the team
     * @param bool              $public       everyone sees it; a private one only its asker and the team
     * @param bool              $pinned       the team put it on top
     * @param bool              $solved       an answer is the answer
     * @param int               $answers      how many answers it has
     * @param int               $sameQuestion how many have the same question
     * @param bool              $mine         the member's own question
     * @param bool              $indexable    public with an answer: for search engines; anything else is noindex
     * @param DateTimeImmutable $createdAt    in UTC
     * @param DateTimeImmutable $activityAt   the last answer or change, in UTC
     * @param string            $url          the question on the team's own site; '' when the team gave no address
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
        public readonly string $url = '',
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     * @param string                  $schema the schema $data is of, for what is wrong with it
     */
    public static function fromArray(array $data, string $schema = 'QuestionSummary'): self
    {
        $f = Fields::of($data, $schema);
        $category = $f->optionalObject('category');

        return new self(
            number: $f->int('number'),
            ref: $f->string('ref'),
            title: $f->string('title'),
            excerpt: $f->string('excerpt'),
            language: $f->string('language'),
            category: $category === null ? null : Label::fromArray($category),
            tags: array_map(Tag::fromArray(...), $f->objects('tags')),
            author: $f->string('author'),
            byTeam: $f->bool('by_team'),
            public: $f->bool('public'),
            pinned: $f->bool('pinned'),
            solved: $f->bool('solved'),
            answers: $f->int('answers'),
            sameQuestion: $f->int('same_question'),
            views: $f->int('views'),
            mine: $f->bool('mine'),
            indexable: $f->bool('indexable'),
            createdAt: $f->time('created_at'),
            activityAt: $f->time('activity_at'),
            url: $f->string('url', false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $required = [
            'number' => $this->number,
            'ref' => $this->ref,
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'language' => $this->language,
        ];

        if ($this->category !== null) {
            $required['category'] = $this->category;
        }

        return Json::object($required + [
            'tags' => $this->tags,
            'author' => $this->author,
            'by_team' => $this->byTeam,
            'public' => $this->public,
            'pinned' => $this->pinned,
            'solved' => $this->solved,
            'answers' => $this->answers,
            'same_question' => $this->sameQuestion,
            'views' => $this->views,
            'mine' => $this->mine,
            'indexable' => $this->indexable,
            'created_at' => Json::time($this->createdAt),
            'activity_at' => Json::time($this->activityAt),
        ], ['url' => $this->url]);
    }
}

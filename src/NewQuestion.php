<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;
use SavageSoftware\Help\Internal\Json;

/**
 * A question to ask (Client::ask). Use named arguments:
 *
 *     new NewQuestion(title: 'Mijn e-bike laadt niet op', body: 'Sinds gisteren …', category: 'reparatie')
 */
final class NewQuestion implements JsonSerializable
{
    /**
     * @param string       $title    10 to 200 characters: the question in a sentence
     * @param string       $body     Markdown, at most 20,000 characters, with images as ![name](image:id)
     *                               from Client::uploadImage
     * @param string       $category a category's slug (Site::$categories); '' for none
     * @param list<string> $tags     tags' slugs (Site::$tags), at most 5
     */
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $category = '',
        public readonly array $tags = [],
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'NewQuestion');

        return new self(
            title: $f->string('title'),
            body: $f->string('body'),
            category: $f->string('category', false),
            tags: $f->strings('tags', false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object(['title' => $this->title, 'body' => $this->body], ['category' => $this->category, 'tags' => $this->tags]);
    }
}

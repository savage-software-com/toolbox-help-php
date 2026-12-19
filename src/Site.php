<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;
use SavageSoftware\Help\Internal\Json;

/**
 * The team's Help (Client::site): its name, introduction, address on the
 * team's own site, categories and tags.
 */
final class Site implements JsonSerializable
{
    /**
     * @param list<Label> $categories
     * @param list<Label> $tags
     * @param string      $contactEmail where people write to the team; '' when the team gave none
     * @param string      $url          the Help on the team's own site; '' when the team gave none
     */
    public function __construct(
        public readonly string $name,
        public readonly string $intro,
        public readonly array $categories = [],
        public readonly array $tags = [],
        public readonly string $contactEmail = '',
        public readonly string $url = '',
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Site');

        return new self(
            name: $f->string('name'),
            intro: $f->string('intro'),
            categories: array_map(Label::fromArray(...), $f->objects('categories')),
            tags: array_map(Label::fromArray(...), $f->objects('tags')),
            contactEmail: $f->string('contact_email', false),
            url: $f->string('url', false),
        );
    }

    /**
     * The category with $slug, or null.
     */
    public function category(string $slug): ?Label
    {
        foreach ($this->categories as $label) {
            if ($label->slug === $slug) {
                return $label;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return Json::object([
            'name' => $this->name,
            'intro' => $this->intro,
            'categories' => $this->categories,
            'tags' => $this->tags,
        ], ['contact_email' => $this->contactEmail, 'url' => $this->url]);
    }
}

<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;

/**
 * A member of the team's Help: someone signed in with a code by mail.
 */
final class Member implements JsonSerializable
{
    /**
     * @param string $name the name they go by (Client::setName)
     */
    public function __construct(
        public readonly string $name,
        public readonly string $email,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Member');

        return new self(name: $f->string('name'), email: $f->string('email'));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['name' => $this->name, 'email' => $this->email];
    }
}

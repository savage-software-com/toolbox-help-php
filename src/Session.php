<?php

declare(strict_types=1);

namespace SavageSoftware\Help;

use DateTimeImmutable;
use JsonSerializable;
use SavageSoftware\Help\Internal\Fields;
use SavageSoftware\Help\Internal\Json;

/**
 * A member signed in with a code (Client::signIn).
 */
final class Session implements JsonSerializable
{
    /**
     * @param string            $session   for the calls of the member (Client::withSession, or the
     *                                     session argument): keep it like a password, never in an address
     * @param DateTimeImmutable $expiresAt in UTC
     * @param bool              $new       a member since this sign-in: let them choose a name
     */
    public function __construct(
        public readonly string $session,
        public readonly DateTimeImmutable $expiresAt,
        public readonly bool $new,
        public readonly Member $member,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $f = Fields::of($data, 'Session');

        return new self(
            session: $f->string('session'),
            expiresAt: $f->time('expires_at'),
            new: $f->bool('new'),
            member: Member::fromArray($f->object('member')),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'session' => $this->session,
            'expires_at' => Json::time($this->expiresAt),
            'new' => $this->new,
            'member' => $this->member,
        ];
    }
}

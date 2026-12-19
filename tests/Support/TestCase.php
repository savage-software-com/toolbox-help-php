<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use SavageSoftware\Help\Client;
use SavageSoftware\Help\Http\Transport;
use SavageSoftware\Help\Testing\FakeHelp;

/**
 * A test whose requests and answers of the API are checked against the
 * contract: a test fails when one does not hold to it.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    /** The fake's now in the tests, in UTC. */
    protected const NOW = '2026-12-14T08:00:00Z';

    /** @var list<CheckingTransport> */
    private array $checking = [];

    protected function checked(Transport $next, string $baseUrl): CheckingTransport
    {
        $checking = new CheckingTransport($next, $baseUrl);
        $this->checking[] = $checking;

        return $checking;
    }

    /**
     * A FakeHelp at NOW.
     */
    protected static function help(string $now = self::NOW): FakeHelp
    {
        $help = new FakeHelp();
        $help->now = static fn (): DateTimeImmutable => new DateTimeImmutable($now, new DateTimeZone('UTC'));

        return $help;
    }

    /**
     * A client of $help whose requests and answers are checked against the
     * contract.
     */
    protected function client(FakeHelp $help, string $key = FakeHelp::SECRET_KEY, ?string $language = null, ?string $session = null): Client
    {
        return new Client($key, FakeHelp::BASE_URL, $this->checked($help, FakeHelp::BASE_URL), $language, 'test-site/1', $session);
    }

    protected function assertPostConditions(): void
    {
        foreach ($this->checking as $checking) {
            self::assertSame([], $checking->problems, 'what the client sent and the API answered must hold to openapi.json');
        }
    }
}

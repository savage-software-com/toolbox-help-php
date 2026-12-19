<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Tests;

use RuntimeException;
use SavageSoftware\Help\ListQuery;
use SavageSoftware\Help\QuestionQuery;
use SavageSoftware\Help\Tests\Support\TestCase;

use function SavageSoftware\Help\Conformance\run;

require_once dirname(__DIR__) . '/bin/conformance.php';

/**
 * The conformance scenario (bin/conformance.php), against FakeHelp: the
 * steps and what it prints. toolbox-dev runs it against a real Help,
 * beside the Go and JS clients.
 */
final class ConformanceTest extends TestCase
{
    public function testTheScenario(): void
    {
        $help = self::help();
        $session = $help->session('conformance@example.test');

        $out = run($this->client($help), $this->client($help, 'help_sk_wrong'), $session, 'Conformance php: does it work?');

        self::assertSame([
            'client' => 'php',
            'site' => 'Fietsen Mol',
            'solved' => '2-mijn-e-bike-laadt-niet-meer-op',
            'accepted' => true,
            'private' => true,
            'mine' => true,
            'hidden' => 'not_found',
            'invalid' => 'Non è tutto giusto; vedi ogni campo.',
            'bad_key' => 'bad_key',
        ], $out);

        self::assertSame(
            '{"client":"php","site":"Fietsen Mol","solved":"2-mijn-e-bike-laadt-niet-meer-op","accepted":true,"private":true,"mine":true,"hidden":"not_found","invalid":"Non è tutto giusto; vedi ogni campo.","bad_key":"bad_key"}',
            json_encode($out, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );

        // The question asked is the member's, private, in no one else's
        // list; the solved one was not counted as a view.
        $mine = $help->client(session: $session)->questions(new ListQuery(mine: true))->questions;
        self::assertCount(1, $mine);
        self::assertSame('Conformance php: does it work?', $mine[0]->title);
        self::assertFalse($mine[0]->public);
        self::assertNull($help->client()->questions()->find($mine[0]->number));
        self::assertSame(41, $help->client()->question(2, new QuestionQuery(noCount: true))->views);

        // A second run asks another question, and finds the same.
        self::assertSame($out, run($this->client($help), $this->client($help, 'help_sk_wrong'), $session, 'Conformance php: once more?'));
    }

    /**
     * A step that does not go: the reason.
     */
    public function testAStepThatFails(): void
    {
        $help = self::help();
        $session = $help->session('conformance@example.test');

        // No solved question a visitor sees.
        $client = $this->client($help);
        $help->setPublic(2, false);

        try {
            run($client, $this->client($help, 'help_sk_wrong'), $session, 'Conformance php: does it work?');
            self::fail('no solved question');
        } catch (RuntimeException $e) {
            self::assertSame('questions: no solved question', $e->getMessage());
        }

        $help->setPublic(2, true);

        try {
            run($client, $this->client($help), $session, 'Conformance php: does it work?');
            self::fail('a key that is right');
        } catch (RuntimeException $e) {
            self::assertSame('site: the key help_sk_wrong was taken', $e->getMessage());
        }
    }

    /**
     * Run as a script without its environment: the reason on stderr, exit
     * 1, nothing on stdout.
     */
    public function testTheScriptWithoutItsEnvironment(): void
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__) . '/bin/conformance.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            ['PATH' => (string) getenv('PATH')],
        );
        self::assertIsResource($process);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        self::assertSame(1, proc_close($process));
        self::assertSame('', $stdout);
        self::assertSame("conformance (php): RuntimeException: HELP_KEY is not set\n", $stderr);
    }
}

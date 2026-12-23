<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Tests;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use SavageSoftware\Help\Client;
use SavageSoftware\Help\ErrorCode;
use SavageSoftware\Help\Exception\ApiException;
use SavageSoftware\Help\Exception\HelpException;
use SavageSoftware\Help\Exception\InvalidKeyException;
use SavageSoftware\Help\Exception\NoSessionException;
use SavageSoftware\Help\Exception\UnexpectedResponseException;
use SavageSoftware\Help\Http\Request;
use SavageSoftware\Help\Http\Response;
use SavageSoftware\Help\ListQuery;
use SavageSoftware\Help\NewQuestion;
use SavageSoftware\Help\QuestionQuery;
use SavageSoftware\Help\QuestionSummary;
use SavageSoftware\Help\Testing\FakeHelp;
use SavageSoftware\Help\Tests\Support\StubTransport;
use SavageSoftware\Help\Tests\Support\TestCase;

final class ClientTest extends TestCase
{
    /** An image of one pixel. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /**
     * The call fails with an ApiException of $code and $status.
     *
     * @param callable(): mixed $call
     */
    private static function refused(callable $call, ErrorCode $code, int $status, string $what = ''): ApiException
    {
        try {
            $call();
        } catch (ApiException $e) {
            self::assertInstanceOf(HelpException::class, $e);
            self::assertSame($code, $e->errorCode, $what . ': ' . $e->getMessage());
            self::assertTrue($e->is($code));
            self::assertSame($code->value, $e->error);
            self::assertSame($status, $e->status, $what);
            self::assertNotSame('', $e->getMessage());

            return $e;
        }

        self::fail(sprintf('%s: no %s', $what, $code->value));
    }

    /**
     * @param list<QuestionSummary> $questions
     *
     * @return list<int>
     */
    private static function numbers(array $questions): array
    {
        return array_map(static fn (QuestionSummary $q): int => $q->number, $questions);
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    public function testTheClientRefusesWhatIsNoKey(): void
    {
        foreach (['', 'agenda_sk_123', 'help_xx_1', 'help_sk_', "help_sk_a\r\nb", 'help_pk_a b'] as $key) {
            try {
                new Client($key);
                self::fail(sprintf('the client took %s', json_encode($key)));
            } catch (InvalidKeyException $e) {
                self::assertInstanceOf(HelpException::class, $e);
            }
        }

        self::assertTrue((new Client(' ' . FakeHelp::SECRET_KEY . "\n"))->isSecret());
        self::assertFalse((new Client(FakeHelp::PUBLIC_KEY))->isSecret());
    }

    /**
     * The visitor goes with a secret key only, as an address and nothing
     * else, and stays with the copies of the client.
     */
    public function testVisitor(): void
    {
        $cases = [
            [FakeHelp::SECRET_KEY, '203.0.113.7', '203.0.113.7'],
            [FakeHelp::SECRET_KEY, '2001:db8::1', '2001:db8::1'],
            [FakeHelp::SECRET_KEY, "203.0.113.7\r\nX-Other: 1", null],
            [FakeHelp::SECRET_KEY, 'unknown', null],
            [FakeHelp::SECRET_KEY, null, null],
            [FakeHelp::PUBLIC_KEY, '203.0.113.7', null],
        ];

        foreach ($cases as [$key, $address, $want]) {
            $transport = new StubTransport(static fn (): Response => new Response(204, [], ''));
            $client = (new Client($key, transport: $transport))->withVisitor($address)->withLanguage('en')->withSession('s');
            $client->signOut();

            self::assertSame($want, $transport->last()->headers[Client::VISITOR_HEADER] ?? null, (string) $address);
        }
    }

    /**
     * The team's Help: its name, introduction, address, and its categories
     * and tags with how many questions have them.
     */
    public function testSite(): void
    {
        $site = $this->client(self::help())->site('en');

        self::assertSame('Fietsen Mol', $site->name);
        self::assertStringStartsWith('Vragen over je fiets', $site->intro);
        self::assertSame('help@fietsenmol.test', $site->contactEmail);
        self::assertSame('https://fietsenmol.test/help', $site->url);
        self::assertSame([['reparatie', 'Reparatie', 2], ['bestellen', 'Bestellen', 0]], array_map(static fn ($l): array => [$l->slug, $l->name, $l->questions], $site->categories));
        self::assertSame([['e-bike', 'E-bike', 1], ['banden', 'Banden', 1]], array_map(static fn ($l): array => [$l->slug, $l->name, $l->questions], $site->tags));
        self::assertSame('Bestellen', $site->category('bestellen')?->name, 'a private question does not count');
        self::assertNull($site->category('nothing'));

        $help = self::help();
        $help->contactEmail = '';
        $help->siteUrl = '';
        $site = $this->client($help)->site();
        self::assertSame(['', ''], [$site->contactEmail, $site->url]);
        self::assertSame('', $this->client($help)->questions()->questions[0]->url, 'no address of the team, no address of a question');
    }

    /**
     * A page of questions: the pinned ones apart on the first page of new,
     * the orders, searching, filtering, pages, and the member's own.
     */
    public function testQuestions(): void
    {
        $help = self::help();
        $client = $this->client($help);

        $list = $client->questions();
        self::assertSame([3, 2], self::numbers($list->questions), 'the newest first; the private one is not there');
        self::assertSame([1], self::numbers($list->pinned));
        self::assertSame([1, false], [$list->page, $list->more]);
        self::assertNotNull($list->find(1));
        self::assertNull($list->find(4));

        $solved = $list->questions[1];
        self::assertSame('2-mijn-e-bike-laadt-niet-meer-op', $solved->ref);
        self::assertSame('Mijn e-bike laadt niet meer op', $solved->title);
        self::assertSame('Sinds gisteren brandt het lampje van de lader niet meer. De accu is twee jaar oud. Wat kan ik doen?', $solved->excerpt);
        self::assertSame('nl', $solved->language);
        self::assertSame(['reparatie', 'Reparatie'], [$solved->category?->slug, $solved->category?->name]);
        self::assertSame([['e-bike', 'E-bike']], array_map(static fn ($t): array => [$t->slug, $t->name], $solved->tags));
        self::assertSame(['Anna', false, true, false, true], [$solved->author, $solved->byTeam, $solved->public, $solved->pinned, $solved->solved]);
        self::assertSame([2, 1, 41], [$solved->answers, $solved->sameQuestion, $solved->views]);
        self::assertSame([false, true], [$solved->mine, $solved->indexable]);
        self::assertEquals(self::at('2026-11-20 18:30'), $solved->createdAt);
        self::assertEquals(self::at('2026-11-21 11:00'), $solved->activityAt);
        self::assertSame('https://fietsenmol.test/help/2-mijn-e-bike-laadt-niet-meer-op', $solved->url);

        $pinned = $list->pinned[0];
        self::assertSame([true, true, 'Sanne van Fietsen Mol', null], [$pinned->byTeam, $pinned->pinned, $pinned->author, $pinned->tags[0] ?? null]);
        self::assertFalse($list->questions[0]->indexable, 'no answer, no search engine');
        self::assertNull($list->questions[0]->category);

        self::assertSame([1, 2, 3], self::numbers($client->questions(new ListQuery(sort: ListQuery::POPULAR))->questions));
        self::assertSame([3, 1], self::numbers($client->questions(new ListQuery(sort: ListQuery::UNANSWERED))->questions));
        self::assertSame([2], self::numbers($client->questions(new ListQuery(sort: ListQuery::SOLVED))->questions));
        self::assertSame([], $client->questions(new ListQuery(sort: ListQuery::SOLVED))->pinned, 'only the plain first page has the pinned apart');

        self::assertSame([2], self::numbers($client->questions(new ListQuery(query: ' Lader  accu '))->questions));
        self::assertSame([2, 1], self::numbers($client->questions(new ListQuery(category: 'reparatie'))->questions));
        self::assertSame([3], self::numbers($client->questions(new ListQuery(tag: 'banden'))->questions));
        self::assertSame([], $client->questions(new ListQuery(page: 2))->questions);
        self::assertSame(2, $client->questions((new ListQuery())->with(page: 2))->page);

        // The member's own: also the private one.
        $anna = $help->session('anna@example.test');
        self::assertSame([4, 3, 2], self::numbers($client->questions(session: $anna)->questions));
        $mine = $client->questions(new ListQuery(mine: true), $anna);
        self::assertSame([4, 2], self::numbers($mine->questions));
        self::assertTrue($mine->questions[0]->mine);
        self::assertFalse($mine->questions[0]->public);
        self::assertSame([3], self::numbers($client->withSession($help->session('bram@example.test'))->questions(new ListQuery(mine: true))->questions));

        $e = self::refused(static fn () => $client->questions(new ListQuery(mine: true), language: 'en'), ErrorCode::SIGN_IN, 401, 'mine without a session');
        self::assertSame('Sign in first with a code by mail; send the session as Help-Member.', $e->getMessage());
        self::assertTrue($e->isSignedOut());

        // A sort that is none: the client sends it, Help says what is wrong.
        $e = self::refused(static fn () => $help->client()->questions(new ListQuery(sort: 'oldest')), ErrorCode::INVALID, 422, 'a sort');
        self::assertSame(['sort' => 'new, popular, unanswered, solved'], $e->fields);

        try {
            $client->questions(new ListQuery(page: -1));
            self::fail('page -1');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }

    /**
     * A question with its answers, the accepted one first; a view counted,
     * or not; a private one only for its asker.
     */
    public function testQuestion(): void
    {
        $help = self::help();
        $client = $this->client($help);

        $q = $client->question(2);
        self::assertSame([2, 42], [$q->number, $q->views], 'a view of a visitor counts');
        self::assertSame("Sinds gisteren brandt het lampje van de lader niet meer.\n\nDe accu is twee jaar oud. Wat kan ik doen?", $q->body);
        self::assertSame("<p>Sinds gisteren brandt het lampje van de lader niet meer.</p>\n<p>De accu is twee jaar oud. Wat kan ik doen?</p>\n", $q->html);
        self::assertSame([], $q->images);
        self::assertSame(['ans_1', 'ans_2'], array_map(static fn ($a): string => $a->id, $q->replies));

        $answer = $q->replies[0];
        self::assertSame(['Sanne van Fietsen Mol', true, true, 1, false, false], [$answer->author, $answer->byTeam, $answer->accepted, $answer->helpful, $answer->mine, $answer->helpfulByMe]);
        self::assertEquals(self::at('2026-11-21 08:45'), $answer->createdAt);
        self::assertStringStartsWith('<p>Kijk eerst', $answer->html);
        self::assertSame('Bram', $q->reply('ans_2')?->author);
        self::assertNull($q->reply('nothing'));
        self::assertSame([false, false], [$q->marks->sameQuestion, $q->marks->follows]);
        self::assertSame([false, false, false], [$q->can->answer, $q->can->accept, $q->can->mark], 'a visitor does nothing');
        self::assertEquals($client->questions(new ListQuery(sort: ListQuery::SOLVED))->questions[0], $q->summary());

        self::assertSame(42, $client->question(2, new QuestionQuery(noCount: true))->views, 'not counted');
        self::assertSame(['ans_1', 'ans_2'], array_map(static fn ($a): string => $a->id, $client->question(2, new QuestionQuery(QuestionQuery::NEWEST))->replies), 'the accepted one stays first');

        // Without the accepted answer: the most helpful first, or the newest.
        $anna = $help->session('anna@example.test');
        self::assertFalse($client->accept(2, 'ans_1', $anna));
        self::assertSame(['ans_1', 'ans_2'], array_map(static fn ($a): string => $a->id, $client->question(2, session: $anna)->replies));
        self::assertSame(['ans_2', 'ans_1'], array_map(static fn ($a): string => $a->id, $client->question(2, new QuestionQuery(answers: QuestionQuery::NEWEST), $anna)->replies));

        // The asker's: not counted, and what they may do.
        $q = $client->question(2, session: $anna);
        self::assertSame([true, false, true], [$q->mine, $q->solved, $q->marks->follows]);
        self::assertSame([true, true, true], [$q->can->answer, $q->can->accept, $q->can->mark]);
        self::assertSame(43, $q->views);

        // A private question: its asker's only.
        $private = $client->question(4, session: $anna);
        self::assertFalse($private->public);
        self::assertSame('bestellen', $private->category?->slug);
        $e = self::refused(static fn () => $client->question(4, language: 'it'), ErrorCode::NOT_FOUND, 404, 'a visitor');
        self::assertSame('Questa domanda non esiste, o non puoi vederla.', $e->getMessage());
        self::refused(fn () => $client->question(4, session: $help->session('bram@example.test')), ErrorCode::NOT_FOUND, 404, 'another member');
        self::refused(static fn () => $client->question(99), ErrorCode::NOT_FOUND, 404, 'no such question');

        try {
            $client->question(0);
            self::fail('question 0');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }

    /**
     * Signing in with a code: once, in time; a new member; the name; signing
     * out.
     */
    public function testSignIn(): void
    {
        $help = self::help();
        $client = $this->client($help);

        self::assertSame("Se l'indirizzo è giusto, trovi un codice nella tua email. Vale un quarto d'ora.", $client->requestCode(' Lars@Example.test ', 'it'));
        $code = $help->lastCode('lars@example.test');
        self::assertNotNull($code);
        self::assertMatchesRegularExpression('/^\d{6}$/', $code);

        $wrong = $code === '000000' ? '111111' : '000000';
        $e = self::refused(static fn () => $client->signIn('lars@example.test', $wrong, 'en'), ErrorCode::CODE, 422, 'a wrong code');
        self::assertSame('This code is wrong or has expired. Check that you use the latest code, or ask for a new one.', $e->getMessage());
        self::assertSame(['code' => 'This code is wrong, or has expired.'], $e->fields);

        $session = $client->signIn('lars@example.test', " $code ");
        self::assertTrue($session->new);
        self::assertSame(['lars', 'lars@example.test'], [$session->member->name, $session->member->email]);
        self::assertEquals(self::at('2026-12-14 08:00')->modify('+30 days'), $session->expiresAt);
        self::assertNotSame('', $session->session);

        self::refused(static fn () => $client->signIn('lars@example.test', $code), ErrorCode::CODE, 422, 'a code works once');

        $lars = $client->withSession($session->session);
        self::assertSame('lars', $lars->me()->name);
        self::assertSame('Lars Mol', $lars->setName('  Lars Mol ')->name);
        self::assertSame('Lars Mol', $lars->me()->name);

        $e = self::refused(static fn () => $lars->setName(' ', language: 'it'), ErrorCode::INVALID, 422, 'no name');
        self::assertSame(['name' => 'Compila questo campo.'], $e->fields);

        // A member signs in again: not new; a code expires.
        $client->requestCode('anna@example.test');
        $again = $client->signIn('anna@example.test', (string) $help->lastCode('anna@example.test'));
        self::assertFalse($again->new);
        self::assertSame('Anna', $again->member->name);

        $client->requestCode('anna@example.test');
        $help->now = static fn (): DateTimeImmutable => self::at('2026-12-14 08:16');
        self::refused(fn () => $client->signIn('anna@example.test', (string) $help->lastCode('anna@example.test')), ErrorCode::CODE, 422, 'an expired code');

        // Signing out ends the session.
        $lars->signOut();
        $e = self::refused(static fn () => $lars->me(language: 'en'), ErrorCode::SIGNED_OUT, 401, 'signed out');
        self::assertSame('You are no longer signed in. Ask for a new code.', $e->getMessage());
        self::assertTrue($e->isSignedOut());
        self::refused(static fn () => $lars->questions(), ErrorCode::SIGNED_OUT, 401, 'a session that ended is no visitor');

        // An address that is none; too many codes; no room for members.
        $e = self::refused(static fn () => $client->requestCode('nope', 'en'), ErrorCode::INVALID, 422, 'no address');
        self::assertSame(['email' => 'An email address such as name@company.com.'], $e->fields);

        for ($i = 0; $i < 4; $i++) {
            $client->requestCode('bram@example.test');
        }

        $client->requestCode('bram@example.test');
        $e = self::refused(static fn () => $client->requestCode('bram@example.test'), ErrorCode::TOO_MANY, 429, 'six codes');
        self::assertSame(3600, $e->retryAfter);

        $help->membersLimit = 3;
        $client->requestCode('mia@example.test');
        self::refused(fn () => $client->signIn('mia@example.test', (string) $help->lastCode('mia@example.test')), ErrorCode::MEMBERS_LIMIT, 403, 'members limit');
    }

    /**
     * Asking, answering, and the marks: same question, follow, helpful,
     * accept, report.
     */
    public function testAskAnswerAndMarks(): void
    {
        $help = self::help();
        $client = $this->client($help);
        $anna = $help->session('anna@example.test');
        $bram = $help->session('bram@example.test');

        $asked = $client->ask(new NewQuestion(title: '  Hoe zet ik mijn bel vast?  ', body: 'Hij draait rond.', category: 'reparatie', tags: ['banden', 'nothing']), $bram, 'en');
        self::assertSame([5, '5-hoe-zet-ik-mijn-bel-vast', 'Hoe zet ik mijn bel vast?'], [$asked->number, $asked->ref, $asked->title]);
        self::assertSame(['en', 'Bram', false, true, false], [$asked->language, $asked->author, $asked->public, $asked->mine, $asked->indexable]);
        self::assertSame('reparatie', $asked->category?->slug);
        self::assertSame(['banden'], array_map(static fn ($t): string => $t->slug, $asked->tags));
        self::assertEquals(self::at(self::NOW), $asked->createdAt);
        self::refused(static fn () => $client->question(5), ErrorCode::NOT_FOUND, 404, 'private');
        self::assertTrue($client->question(5, session: $bram)->marks->follows, 'the asker follows it');

        $e = self::refused(static fn () => $client->ask(new NewQuestion('Corta', '', 'nothing', ['banden', 'e-bike', 'x']), $bram, 'it'), ErrorCode::INVALID, 422, 'invalid');
        self::assertSame('Non è tutto giusto; vedi ogni campo.', $e->getMessage());
        self::assertSame([
            'title' => 'Almeno 10 caratteri: fai la tua domanda in una frase.',
            'body' => 'Compila questo campo.',
            'category' => "Scegli una categoria dall'elenco.",
        ], $e->fields);

        // Answering: a public question, or one's own.
        $answered = $client->answer(3, ' Schwalbe Marathon, 40 mm. ', $anna);
        self::assertEquals(self::at(self::NOW), $answered->createdAt);
        $q = $client->question(3, session: $anna);
        self::assertSame([1, 'Schwalbe Marathon, 40 mm.', true], [$q->answers, $q->replies[0]->body, $q->replies[0]->mine]);
        self::assertTrue($q->marks->follows, 'who answers follows it');
        self::assertSame('Anna', $q->replies[0]->author);

        self::assertNotSame('', $client->answer(5, 'Opgelost.', $bram)->id);
        self::refused(static fn () => $client->answer(5, 'Hoi', $anna), ErrorCode::NOT_FOUND, 404, "another's private question");
        $e = self::refused(static fn () => $client->answer(3, ' ', $anna, 'en'), ErrorCode::INVALID, 422, 'no answer');
        self::assertSame(['body' => 'Fill this in.'], $e->fields);

        // The same question: not one's own; on, and off again.
        self::refused(static fn () => $client->toggleSame(3, $bram), ErrorCode::FORBIDDEN, 403, 'own question');
        self::assertTrue($client->toggleSame(1, $anna));
        self::assertSame(1, $client->question(1, session: $anna)->sameQuestion);
        self::assertTrue($client->question(1, session: $anna)->marks->sameQuestion);
        self::assertTrue($client->question(1, session: $anna)->marks->follows, 'the same question follows it');
        self::assertFalse($client->toggleSame(1, $anna));

        self::assertFalse($client->toggleFollow(1, $anna));
        self::assertTrue($client->toggleFollow(1, $anna));

        // Helpful: not one's own answer.
        $answerId = $q->replies[0]->id;
        self::refused(static fn () => $client->toggleHelpful(3, $answerId, $anna), ErrorCode::FORBIDDEN, 403, 'own answer');
        self::assertTrue($client->toggleHelpful(3, $answerId, $bram));
        self::assertTrue($client->question(3, session: $bram)->replies[0]->helpfulByMe);
        self::assertSame(1, $client->question(3, new QuestionQuery(noCount: true))->replies[0]->helpful);
        self::assertFalse($client->toggleHelpful(3, $answerId, $bram));
        self::refused(static fn () => $client->toggleHelpful(3, 'ans_1', $bram), ErrorCode::NOT_FOUND, 404, 'an answer of another question');

        // Accepting: the asker only.
        self::refused(static fn () => $client->accept(3, $answerId, $anna), ErrorCode::FORBIDDEN, 403, 'not the asker');
        self::assertTrue($client->accept(3, $answerId, $bram));
        self::assertTrue($client->question(3, session: $bram)->solved);
        self::assertFalse($client->accept(3, $answerId, $bram));
        self::refused(static fn () => $client->accept(3, 'nothing', $bram), ErrorCode::NOT_FOUND, 404, 'no such answer');

        // Reporting the question, or an answer.
        $client->report(3, '', 'Reclame.', $anna);
        $client->report(2, 'ans_2', 'Klopt niet.', $anna);
        self::assertSame([
            ['number' => 3, 'answer' => '', 'reporter' => 'mem_anna', 'reason' => 'Reclame.'],
            ['number' => 2, 'answer' => 'ans_2', 'reporter' => 'mem_anna', 'reason' => 'Klopt niet.'],
        ], $help->reports());
        $e = self::refused(static fn () => $client->report(3, '', '', $anna, 'en'), ErrorCode::INVALID, 422, 'no reason');
        self::assertSame(['reason' => 'Fill this in.'], $e->fields);
        self::refused(static fn () => $client->report(3, 'nothing', 'x', $anna), ErrorCode::NOT_FOUND, 404, 'no such answer');

        // A name changes on what the member wrote.
        $client->setName('Anna de Vries', $anna);
        self::assertSame('Anna de Vries', $client->question(3, session: $anna)->replies[0]->author);
        self::assertSame('Anna de Vries', $client->question(2)->author);
    }

    /**
     * An image for a question: its Markdown in the text, its signed address
     * in the question.
     */
    public function testUploadImage(): void
    {
        $help = self::help();
        $client = $this->client($help);
        $anna = $help->session('anna@example.test');
        $png = (string) base64_decode(self::PNG, true);

        $image = $client->uploadImage('C:\\Foto\'s\\lader_[1].png', 'image/png', $png, $anna);
        self::assertSame('lader 1', $image->name, 'the name of the file, without its folder, extension and Markdown');
        self::assertSame('![' . $image->name . '](image:' . $image->id . ')', $image->markdown);
        self::assertStringStartsWith(FakeHelp::BASE_URL . '/images/' . $image->id . '?t=', $image->url);

        // The image at its address: no key.
        $shown = $help->send(new Request('GET', $image->url));
        self::assertSame([200, 'image/png', $png], [$shown->status, $shown->header('Content-Type'), $shown->body]);
        self::assertSame(404, $help->send(new Request('GET', FakeHelp::BASE_URL . '/images/' . $image->id . '?t=x'))->status);

        $asked = $client->ask(new NewQuestion('Is mijn lader stuk?', "Zie de foto:\n\n" . $image->markdown), $anna);
        $q = $client->question($asked->number, session: $anna);
        self::assertSame([[$image->id, 1, 1]], array_map(static fn ($i): array => [$i->id, $i->width, $i->height], $q->images));
        self::assertStringContainsString('<img src="' . htmlspecialchars($q->images[0]->url) . '" alt="' . htmlspecialchars($image->name) . '">', $q->html);
        self::assertSame('Zie de foto:', $q->excerpt);

        self::assertSame('afbeelding', $client->uploadImage('', 'image/png', $png, $anna)->name);

        $e = self::refused(static fn () => $client->uploadImage('a.png', 'image/png', 'not an image', $anna, 'en'), ErrorCode::INVALID, 422, 'no image');
        self::assertSame(['image' => 'Choose an image: PNG, JPEG, WebP or GIF.'], $e->fields);

        $e = self::refused(static fn () => $client->uploadImage('big.png', 'image/png', str_repeat('x', (10 << 20) + 1), $anna, 'en'), ErrorCode::TOO_LARGE, 413, 'too large');
        self::assertSame('An image can be at most 10 MB.', $e->getMessage());

        try {
            $client->uploadImage('a.png', 'text/plain', $png, $anna);
            self::fail('text/plain');
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }

    /**
     * A call for a member without a session is not sent.
     */
    public function testACallForAMemberWithoutASession(): void
    {
        $stub = new StubTransport(static fn (Request $r): Response => new Response(500));
        $client = new Client(FakeHelp::SECRET_KEY, transport: $stub);

        $calls = [
            'ask' => static fn () => $client->ask(new NewQuestion('Een vraag van tien', 'x')),
            'answer' => static fn () => $client->answer(1, 'x'),
            'toggleSame' => static fn () => $client->toggleSame(1),
            'toggleFollow' => static fn () => $client->toggleFollow(1),
            'accept' => static fn () => $client->accept(1, 'a'),
            'toggleHelpful' => static fn () => $client->toggleHelpful(1, 'a'),
            'report' => static fn () => $client->report(1, '', 'x'),
            'signOut' => static fn () => $client->signOut(),
            'me' => static fn () => $client->me(),
            'setName' => static fn () => $client->setName('x'),
            'uploadImage' => static fn () => $client->uploadImage('a', 'image/png', 'x'),
            'an empty session' => static fn () => $client->withSession(' ')->me(),
        ];

        foreach ($calls as $what => $call) {
            try {
                $call();
                self::fail($what);
            } catch (NoSessionException $e) {
                self::assertInstanceOf(HelpException::class, $e);
                self::assertStringContainsString('for a member signed in', $e->getMessage());
            }
        }

        self::assertSame([], $stub->requests);

        // With the client's session, or the call's.
        $help = self::help();
        $anna = $help->session('anna@example.test');
        self::assertSame('Anna', $this->client($help, session: $anna)->me()->name);
        self::assertSame('Anna', $this->client($help)->me($anna)->name);
        self::assertSame('Bram', $this->client($help, session: $anna)->me($help->session('bram@example.test'))->name);

        // A session HTTP cannot carry is not sent: Help says to sign in.
        $e = self::refused(static fn () => $help->client()->me("{$anna}\r\nX-Evil: 1"), ErrorCode::SIGN_IN, 401, 'a session HTTP cannot carry');
        self::assertTrue($e->isSignedOut());
    }

    /**
     * The key and the team: a wrong key, a public key from a server or a
     * site not of the team, a secret key from a browser, a team whose access
     * ended, too many requests, and work that fails.
     */
    public function testRefusals(): void
    {
        $help = self::help();

        $e = self::refused(fn () => $this->client($help, 'help_sk_wrong')->site('en'), ErrorCode::BAD_KEY, 401, 'a wrong key');
        self::assertSame('The key is wrong, or revoked. Send it as Authorization: Bearer …', $e->getMessage());

        // The client never sends an Origin: a public key from a server is
        // refused.
        self::refused(fn () => $this->client($help, FakeHelp::PUBLIC_KEY)->site(), ErrorCode::ORIGIN, 403, 'a public key from a server');

        // As a browser sends them.
        $browser = static fn (string $key, string $origin): Response => $help->send(new Request('GET', FakeHelp::BASE_URL . '/site?lang=en', [
            'Authorization' => 'Bearer ' . $key,
            'Origin' => $origin,
        ]));

        self::assertSame(200, $browser(FakeHelp::PUBLIC_KEY, 'https://fietsenmol.test')->status);
        self::refused(static fn () => throw ApiException::fromResponse($browser(FakeHelp::PUBLIC_KEY, 'https://elsewhere.test')), ErrorCode::ORIGIN, 403, 'another site');
        self::refused(static fn () => throw ApiException::fromResponse($browser(FakeHelp::SECRET_KEY, 'https://fietsenmol.test')), ErrorCode::SECRET_IN_BROWSER, 403, 'a secret key in a browser');

        $client = $this->client($help);

        $help->active = false;
        $e = self::refused(static fn () => $client->site('it'), ErrorCode::ENDED, 403, 'ended');
        self::assertSame("L'accesso di questo team a Help è terminato.", $e->getMessage());
        $help->active = true;

        $help->tooMany = true;
        $e = self::refused(static fn () => $client->questions(), ErrorCode::TOO_MANY, 429, 'too many');
        self::assertSame(60, $e->retryAfter);
        $help->tooMany = false;

        $help->failing = true;
        $e = self::refused(static fn () => $client->site('en'), ErrorCode::SERVER_ERROR, 500, 'failed');
        self::assertStringStartsWith('Something went wrong processing this (fake-', $e->getMessage());
        self::assertNull($e->retryAfter);
        $help->failing = false;

        self::refused(static fn () => $client->me('no-such-session'), ErrorCode::SIGNED_OUT, 401, 'no such session');
        self::assertSame('Fietsen Mol', $client->site()->name);
    }

    /**
     * A body Help does not understand: bad_json. The client never sends one,
     * so the fake is asked directly.
     */
    public function testBadJson(): void
    {
        $help = self::help();
        $anna = $help->session('anna@example.test');

        $bodies = [
            ['POST', '/questions', '{"title": "Een vraag van tien", "body": "x", "colour": "red"}'],
            ['POST', '/questions', '[1]'],
            ['POST', '/questions', '{"title": 1, "body": "x"}'],
            ['POST', '/questions', '{"title": "Een vraag van tien", "body": "x", "tags": "banden"}'],
            ['POST', '/questions/3/answers', 'not json'],
            ['POST', '/members/code', '{"email": ["a@example.test"]}'],
            ['PUT', '/members/me', ''],
        ];

        foreach ($bodies as [$method, $path, $body]) {
            $headers = ['Authorization' => 'Bearer ' . FakeHelp::SECRET_KEY, 'Content-Type' => 'application/json', Client::MEMBER_HEADER => $anna];

            $response = $help->send(new Request($method, FakeHelp::BASE_URL . $path . '?lang=en', $headers, $body));
            $e = self::refused(static fn () => throw ApiException::fromResponse($response), ErrorCode::BAD_JSON, 400, $body);
            self::assertSame('The data is not valid JSON, or has fields the API does not know.', $e->getMessage());
        }
    }

    /**
     * The key, the language (lang and Accept-Language), the session, the
     * User-Agent, the query, the body; never an Origin.
     */
    public function testWhatTheClientSends(): void
    {
        $member = '{"name": "Anna", "email": "anna@example.test"}';
        $summary = '{"number": 5, "ref": "5-x", "title": "Een vraag van tien", "excerpt": "", "language": "nl", "tags": [], "author": "Anna",'
            . ' "by_team": false, "public": false, "pinned": false, "solved": false, "answers": 0, "same_question": 0, "views": 0,'
            . ' "mine": true, "indexable": false, "created_at": "2026-12-14T08:00:00Z", "activity_at": "2026-12-14T08:00:00Z"}';
        $stub = new StubTransport(static fn (Request $r): Response => match (true) {
            $r->path() === '/api/v1/questions' && $r->method === 'POST' => new Response(201, ['Content-Type' => 'application/json'], $summary),
            $r->path() === '/api/v1/questions' => new Response(200, ['Content-Type' => 'application/json'], '{"questions": [], "pinned": [], "page": 1, "more": false}'),
            $r->path() === '/api/v1/site' => new Response(200, ['Content-Type' => 'application/json'], '{"name": "n", "intro": "", "categories": [], "tags": []}'),
            $r->path() === '/api/v1/images' => new Response(201, ['Content-Type' => 'application/json'], '{"id": "i", "name": "n", "url": "https://help.example.test/api/v1/images/i?t=x", "markdown": "![n](image:i)"}'),
            str_ends_with($r->path(), '/report'), $r->method === 'DELETE' => new Response(204),
            str_ends_with($r->path(), '/answers') => new Response(201, ['Content-Type' => 'application/json'], '{"id": "ans_9", "created_at": "2026-12-14T08:00:00.5Z"}'),
            str_ends_with($r->path(), '/code') => new Response(202, ['Content-Type' => 'application/json'], '{"message": "m"}'),
            default => str_starts_with($r->path(), '/api/v1/questions/')
                ? new Response(200, ['Content-Type' => 'application/json'], '{"on": true}')
                : new Response(200, ['Content-Type' => 'application/json'], $member),
        });
        $base = 'https://help.example.test/api/v1';

        $client = new Client(FakeHelp::SECRET_KEY, $base . '/', $this->checked($stub, $base), userAgent: 'test-site/1', session: 's3ss');
        $client->me();

        $request = $stub->last();
        self::assertSame('GET', $request->method);
        self::assertSame($base . '/members/me', $request->url);
        self::assertSame('Bearer ' . FakeHelp::SECRET_KEY, $request->header('Authorization'));
        self::assertSame('s3ss', $request->header('Help-Member'));
        self::assertSame('test-site/1 toolbox-help-php/' . Client::VERSION, $request->header('User-Agent'));
        self::assertSame('application/json', $request->header('Accept'));
        self::assertSame('', $request->header('Accept-Language'));
        self::assertSame('', $request->header('Origin'));
        self::assertSame('', $request->header('Content-Type'));
        self::assertNull($request->body);

        // The site, a code and signing in never send a session.
        $client->site('en');
        self::assertSame($base . '/site?lang=en', $stub->last()->url);
        self::assertSame('en', $stub->last()->header('Accept-Language'));
        self::assertSame('', $stub->last()->header('Help-Member'));
        $client->requestCode('anna@example.test');
        self::assertSame('{"email":"anna@example.test"}', $stub->last()->body);
        self::assertSame('', $stub->last()->header('Help-Member'));

        $italian = $client->withLanguage('IT')->withSession(null);
        $italian->questions(new ListQuery(sort: ListQuery::SOLVED, query: ' bel  & fiets ', category: 'reparatie', tag: 'e-bike', page: 2));
        self::assertSame($base . '/questions?sort=solved&q=bel%20%20%26%20fiets&category=reparatie&tag=e-bike&page=2&lang=it', $stub->last()->url);
        self::assertSame('IT', $stub->last()->header('Accept-Language'));
        self::assertSame('', $stub->last()->header('Help-Member'), 'a copy without the session');
        self::assertSame('test-site/1 toolbox-help-php/' . Client::VERSION, $stub->last()->header('User-Agent'));

        $italian->questions(new ListQuery(mine: true), 'other', 'nl');
        self::assertSame(['mine' => '1', 'lang' => 'nl'], $stub->last()->query());
        self::assertSame('other', $stub->last()->header('Help-Member'));

        // Any language of the team goes as lang too, such as Danish (HLP-105).
        $client->me(language: 'da');
        self::assertSame(['lang' => 'da'], $stub->last()->query());
        self::assertSame('da', $stub->last()->header('Accept-Language'));

        // A tag with a region goes as Accept-Language only, so the API picks
        // the nearest.
        $client->me(language: 'de-CH');
        self::assertSame([], $stub->last()->query());
        self::assertSame('de-CH', $stub->last()->header('Accept-Language'));

        $client->me(language: "it\r\nX-Evil: 1");
        self::assertSame([], $stub->last()->query());
        self::assertSame('', $stub->last()->header('Accept-Language'), 'a language HTTP cannot carry is not sent');

        $client->ask(new NewQuestion(title: 'Caffè o tè, una domanda?', body: 'Vedi ![a](image:i)', category: 'bar', tags: ['caffè']));
        self::assertSame('POST', $stub->last()->method);
        self::assertSame('{"title":"Caffè o tè, una domanda?","body":"Vedi ![a](image:i)","category":"bar","tags":["caffè"]}', $stub->last()->body);
        self::assertSame('application/json', $stub->last()->header('Content-Type'));

        $client->ask(new NewQuestion('Een vraag van tien', ''));
        self::assertSame('{"title":"Een vraag van tien","body":""}', $stub->last()->body, 'no category, no tags: no fields');

        self::assertEquals(new DateTimeImmutable('2026-12-14 08:00:00.5', new DateTimeZone('UTC')), $client->answer(5, 'Ja.')->createdAt);
        self::assertSame([$base . '/questions/5/answers', '{"body":"Ja."}'], [$stub->last()->url, $stub->last()->body]);

        foreach ([
            [static fn () => $client->toggleSame(5), '/questions/5/same', null],
            [static fn () => $client->toggleFollow(5), '/questions/5/follow', null],
            [static fn () => $client->accept(5, 'ans_1'), '/questions/5/accept', '{"answer":"ans_1"}'],
            [static fn () => $client->toggleHelpful(5, 'a/b c'), '/questions/5/answers/a%2Fb%20c/helpful', null],
        ] as [$call, $path, $body]) {
            self::assertTrue($call());
            self::assertSame(['POST', $base . $path, $body], [$stub->last()->method, $stub->last()->url, $stub->last()->body]);
        }

        $client->report(5, '', 'Spam.');
        self::assertSame('{"reason":"Spam."}', $stub->last()->body);
        $client->report(5, 'ans_1', 'Spam.');
        self::assertSame('{"answer":"ans_1","reason":"Spam."}', $stub->last()->body);

        $client->setName('Anna');
        self::assertSame(['PUT', '{"name":"Anna"}'], [$stub->last()->method, $stub->last()->body]);

        $client->signOut();
        self::assertSame(['DELETE', $base . '/members/session', 's3ss'], [$stub->last()->method, $stub->last()->url, $stub->last()->header('Help-Member')]);

        $client->uploadImage(' lader.png ', 'Image/PNG', "\x89PNG", language: 'en');
        self::assertSame([$base . '/images?name=lader.png&lang=en', "\x89PNG", 'image/png'], [$stub->last()->url, $stub->last()->body, $stub->last()->header('Content-Type')]);
        $client->uploadImage('', 'image/gif', 'GIF89a');
        self::assertSame($base . '/images', $stub->last()->url);

        $stub = new StubTransport(static fn (Request $r): Response => new Response(201, ['Content-Type' => 'application/json'],
            '{"session": "t", "expires_at": "2027-01-13T08:00:00Z", "new": true, "member": ' . $member . '}'));
        (new Client(FakeHelp::SECRET_KEY, $base, $this->checked($stub, $base), session: 'old'))->signIn('anna@example.test', ' 123456 ');
        self::assertSame('{"email":"anna@example.test","code":"123456"}', $stub->last()->body);
        self::assertSame('', $stub->last()->header('Help-Member'), 'signing in never sends an old session');

        $stub = new StubTransport(static fn (Request $r): Response => new Response(200, ['Content-Type' => 'application/json'], '{"number": 5}'));
        try {
            (new Client(FakeHelp::SECRET_KEY, $base, $stub))->question(5, new QuestionQuery(QuestionQuery::NEWEST, true));
        } catch (UnexpectedResponseException) {
            self::assertSame($base . '/questions/5?answers=newest&count=0', $stub->last()->url);
        }
    }

    /**
     * An answer that is no JSON of the API still becomes an ApiException,
     * with the wait of Retry-After; an error this client does not know yet
     * keeps its code as it came.
     */
    public function testErrorsThatAreNotJson(): void
    {
        $stub = new StubTransport(static fn (Request $r): Response => new Response(429, ['Retry-After' => '60', 'Content-Type' => 'text/plain; charset=utf-8'], "slow down\n"));

        try {
            (new Client(FakeHelp::SECRET_KEY, transport: $stub))->site();
            self::fail('a 429');
        } catch (ApiException $e) {
            self::assertSame(429, $e->status);
            self::assertNull($e->errorCode);
            self::assertSame('', $e->error);
            self::assertSame(60, $e->retryAfter);
            self::assertSame('slow down', $e->getMessage());
            self::assertFalse($e->isSignedOut());
        }

        $stub = new StubTransport(static fn (Request $r): Response => new Response(413, ['Content-Type' => 'text/plain; charset=utf-8'], "Request Entity Too Large\n"));

        try {
            (new Client(FakeHelp::SECRET_KEY, transport: $stub))->uploadImage('a', 'image/png', 'x', 's');
            self::fail('a 413');
        } catch (ApiException $e) {
            self::assertSame([413, null, 'Request Entity Too Large'], [$e->status, $e->errorCode, $e->getMessage()]);
        }

        $stub = new StubTransport(static fn (Request $r): Response => new Response(502));

        try {
            (new Client(FakeHelp::SECRET_KEY, transport: $stub))->site();
            self::fail('a 502');
        } catch (ApiException $e) {
            self::assertSame('HTTP 502', $e->getMessage());
            self::assertNull($e->retryAfter);
        }

        $stub = new StubTransport(static fn (Request $r): Response => new Response(409, ['Content-Type' => 'application/json'], '{"error": "brand_new", "message": "Something new.", "fields": {"a": "b", "c": 1}}'));

        try {
            (new Client(FakeHelp::SECRET_KEY, transport: $stub))->toggleFollow(1, 's');
            self::fail('a 409');
        } catch (ApiException $e) {
            self::assertNull($e->errorCode);
            self::assertSame('brand_new', $e->error);
            self::assertSame('Something new.', $e->getMessage());
            self::assertSame(['a' => 'b'], $e->fields, 'a field that is not the contract\'s is left out');
        }
    }

    /**
     * An answer the API took but that is no JSON of it, or not what the
     * contract says, is an UnexpectedResponseException.
     */
    public function testAnswersThatAreNotTheContracts(): void
    {
        $answers = [
            'not JSON' => [new Response(200, ['Content-Type' => 'text/html'], '<html>'), 'no JSON of the API'],
            'a list' => [new Response(200, ['Content-Type' => 'application/json'], '[1, 2]'), 'no object of the API'],
            'a field missing' => [new Response(200, [], '{"name": "n", "intro": "", "categories": []}'), 'Site.tags is missing'],
            'a field of another type' => [new Response(200, [], '{"name": "n", "intro": "", "categories": [{"slug": "a", "name": "A", "questions": "3"}], "tags": []}'), 'Label.questions is no integer'],
        ];

        foreach ($answers as $what => [$response, $message]) {
            $client = new Client(FakeHelp::SECRET_KEY, transport: new StubTransport(static fn (Request $r): Response => $response));

            try {
                $client->site();
                self::fail($what);
            } catch (UnexpectedResponseException $e) {
                self::assertStringContainsString($message, $e->getMessage(), $what);
            }
        }

        $client = new Client(FakeHelp::SECRET_KEY, transport: new StubTransport(static fn (Request $r): Response => new Response(201, [], '{"id": "a", "created_at": "14 December"}')));

        try {
            $client->answer(1, 'x', 's');
            self::fail('a time that is no time');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('NewAnswerResult.created_at is no RFC 3339 time', $e->getMessage());
        }

        $client = new Client(FakeHelp::SECRET_KEY, transport: new StubTransport(static fn (Request $r): Response => new Response(200, [], '{"on": "yes"}')));

        try {
            $client->toggleSame(1, 's');
            self::fail('a mark that is no boolean');
        } catch (UnexpectedResponseException $e) {
            self::assertStringContainsString('Toggled.on is no boolean', $e->getMessage());
        }

        // A field the contract does not know yet is no problem.
        $client = new Client(FakeHelp::SECRET_KEY, transport: new StubTransport(static fn (Request $r): Response => new Response(200, [], '{"name": "n", "intro": "", "categories": [], "tags": [], "new": {}}')));
        self::assertSame('n', $client->site()->name);
    }
}

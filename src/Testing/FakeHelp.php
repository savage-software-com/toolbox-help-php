<?php

declare(strict_types=1);

namespace SavageSoftware\Help\Testing;

use Closure;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use SavageSoftware\Help\Answer;
use SavageSoftware\Help\AnswerResult;
use SavageSoftware\Help\Can;
use SavageSoftware\Help\Client;
use SavageSoftware\Help\ErrorCode;
use SavageSoftware\Help\Http\Request;
use SavageSoftware\Help\Http\Response;
use SavageSoftware\Help\Http\Transport;
use SavageSoftware\Help\Image;
use SavageSoftware\Help\ImageRef;
use SavageSoftware\Help\Internal\Json;
use SavageSoftware\Help\Label;
use SavageSoftware\Help\Language;
use SavageSoftware\Help\Marks;
use SavageSoftware\Help\Member;
use SavageSoftware\Help\Question;
use SavageSoftware\Help\QuestionList;
use SavageSoftware\Help\QuestionSummary;
use SavageSoftware\Help\Session;
use SavageSoftware\Help\Site;
use SavageSoftware\Help\Tag;

/**
 * A Help in memory with its API, to test a site or an app without a
 * network: give it to the client as its transport. It has the Help of a
 * bicycle shop with two categories, two tags, two members (Anna and Bram)
 * and four questions: a pinned one of the team, one solved by the team's
 * answer, one without answers, and a private one of Anna. Members sign in
 * with a code it "mails" (lastCode), or at once with session(). It does
 * what Help does: a private question only for its asker, marks that go on
 * and off, the asker accepting an answer, a code that works once. Its
 * answers follow the same contract (openapi.json) as Help's, and its
 * messages are Help's own, in nl, en and it.
 *
 *     $help = new FakeHelp();
 *     $client = $help->client(session: $help->session('anna@example.test'));
 *     $mine = $client->questions(new ListQuery(mine: true));
 *
 * Change its public properties before the first request, or between two.
 */
final class FakeHelp implements Transport
{
    /** A secret key of the team: made up, for tests only. */
    public const SECRET_KEY = 'help_sk_test_00000000000000000000000000000000';

    /** A public key of the team: made up, for tests only. */
    public const PUBLIC_KEY = 'help_pk_test_00000000000000000000000000000000';

    /** Where the fake lives; nothing is ever sent there. */
    public const URL = 'https://help.test';

    /** The address of its API, for the client's $baseUrl. */
    public const BASE_URL = self::URL . self::API;

    /** The name the team answers with. */
    public const TEAM = 'Sanne van Fietsen Mol';

    private const API = '/api/v1';

    /** Questions a page. */
    private const PAGE = 20;

    /** Codes an address gets an hour. */
    private const CODES_PER_HOUR = 5;

    /** Tries of a code. */
    private const CODE_TRIES = 5;

    /** The largest image, as Help has it. */
    private const MAX_IMAGE_BYTES = 10 << 20;

    /** Images a member has sent that are in no text yet, at most. */
    private const MAX_PENDING = 50;

    /** The name of the team's Help. */
    public string $name = 'Fietsen Mol';

    /** Its introduction. */
    public string $intro = 'Vragen over je fiets, je bestelling en reparaties: zoek, of stel je vraag.';

    /** Where people write to the team; '' for none. */
    public string $contactEmail = 'help@fietsenmol.test';

    /** The Help on the team's own site, for the addresses of its questions; '' for none. */
    public string $siteUrl = 'https://fietsenmol.test/help';

    /** @var list<string> the sites the public key works from */
    public array $origins = ['https://fietsenmol.test'];

    /** Whether the team's access to Help goes on; false answers `ended`. */
    public bool $active = true;

    /** Whether the API counts too many requests: `too_many`, with Retry-After. */
    public bool $tooMany = false;

    /** Whether the work fails: `server_error`. */
    public bool $failing = false;

    /** How many members the team's package allows; 0 for no limit. */
    public int $membersLimit = 0;

    /** @var list<array{slug: string, name: string}> the categories */
    public array $categories = [
        ['slug' => 'reparatie', 'name' => 'Reparatie'],
        ['slug' => 'bestellen', 'name' => 'Bestellen'],
    ];

    /** @var list<array{slug: string, name: string}> the tags */
    public array $tags = [
        ['slug' => 'e-bike', 'name' => 'E-bike'],
        ['slug' => 'banden', 'name' => 'Banden'],
    ];

    /** @var Closure(): DateTimeImmutable the time of the fake */
    public Closure $now;

    /** @var array<string, array{email: string, name: string}> by id */
    private array $members = [];

    /** @var array<string, array{member: string, expires: DateTimeImmutable}> by token */
    private array $sessions = [];

    /** @var array<string, list<array{code: string, created: DateTimeImmutable, expires: DateTimeImmutable, attempts: int, used: bool}>> by address */
    private array $codes = [];

    /** @var array<int, StoredQuestion> by number */
    private array $questions = [];

    /** @var array<string, StoredAnswer> by id, oldest first */
    private array $answers = [];

    /**
     * @var array<string, array{name: string, type: string, data: string, width: int, height: int, uploader: string,
     *     number: int|null}> by id
     */
    private array $images = [];

    /** @var list<array{number: int, answer: string, reporter: string, reason: string}> */
    private array $reports = [];

    private int $next = 0;

    public function __construct()
    {
        $this->now = static fn (): DateTimeImmutable => new DateTimeImmutable('now', new DateTimeZone('UTC'));

        $this->members = [
            'mem_anna' => ['email' => 'anna@example.test', 'name' => 'Anna'],
            'mem_bram' => ['email' => 'bram@example.test', 'name' => 'Bram'],
        ];

        $at = static fn (string $time): DateTimeImmutable => new DateTimeImmutable($time, new DateTimeZone('UTC'));

        $this->questions = [
            1 => new StoredQuestion(
                'Hoe lang duurt een reparatie?',
                'Meestal is je fiets **binnen twee werkdagen** klaar. Voor onderdelen die we bestellen duurt het langer; we bellen je dan.',
                $at('2026-11-02T09:00:00Z'), null, self::TEAM, category: 'reparatie', pinned: true,
            ),
            2 => new StoredQuestion(
                'Mijn e-bike laadt niet meer op',
                "Sinds gisteren brandt het lampje van de lader niet meer.\n\nDe accu is twee jaar oud. Wat kan ik doen?",
                $at('2026-11-20T18:30:00Z'), 'mem_anna', category: 'reparatie', tags: ['e-bike'],
            ),
            3 => new StoredQuestion(
                'Welke banden passen op een stadsfiets?',
                'Ik zoek bredere banden voor mijn stadsfiets met 28 inch wielen.',
                $at('2026-12-01T12:00:00Z'), 'mem_bram', tags: ['banden'],
            ),
            4 => new StoredQuestion(
                'Kan ik mijn bestelling nog wijzigen?',
                'Ik heb gisteren een fietstas besteld, maar ik wil een andere kleur.',
                $at('2026-12-05T08:15:00Z'), 'mem_anna', public: false, category: 'bestellen',
            ),
        ];

        $this->answers = [
            'ans_1' => new StoredAnswer(2, 'Kijk eerst of de stekker van de lader goed in de accu zit. Brandt het lampje dan nog niet, breng de lader langs: we testen hem gratis.',
                null, self::TEAM, $at('2026-11-21T08:45:00Z'), ['mem_bram']),
            'ans_2' => new StoredAnswer(2, 'Bij mij was het de zekering in de stekker.', 'mem_bram', '', $at('2026-11-21T10:00:00Z')),
        ];

        $solved = $this->questions[2];
        $solved->accepted = 'ans_1';
        $solved->activity = $at('2026-11-21T11:00:00Z');
        $solved->views = 41;
        $solved->same = ['mem_bram'];
        $solved->follows = ['mem_anna', 'team', 'mem_bram'];
        $this->questions[1]->views = 120;
        $this->questions[3]->views = 7;
        $this->next = 2;
    }

    /**
     * A client of the fake, with its secret key unless another is given, and
     * the session of a member when one is given.
     */
    public function client(string $key = self::SECRET_KEY, ?string $language = null, ?string $userAgent = null, ?string $session = null): Client
    {
        return new Client($key, self::BASE_URL, $this, $language, $userAgent, $session);
    }

    /**
     * A session of the member with $email, signed in as with a code: a
     * member from now on when they were not.
     */
    public function session(string $email): string
    {
        $email = strtolower(trim($email));
        $id = $this->memberByEmail($email) ?? $this->newMember($email);

        return $this->openSession($id);
    }

    /**
     * The last code mailed to $email, or null.
     */
    public function lastCode(string $email): ?string
    {
        $codes = $this->codes[strtolower(trim($email))] ?? [];
        $last = end($codes);

        return $last === false ? null : $last['code'];
    }

    /**
     * The reports the team got, oldest first: of a question, or of one of its
     * answers ('' for the question), by whom (a member's id) and why.
     *
     * @return list<array{number: int, answer: string, reporter: string, reason: string}>
     */
    public function reports(): array
    {
        return $this->reports;
    }

    /**
     * Makes question $number public, or private again, as the team does.
     */
    public function setPublic(int $number, bool $public): void
    {
        if (isset($this->questions[$number])) {
            $this->questions[$number]->public = $public;
        }
    }

    public function send(Request $request): Response
    {
        $l = self::language($request);

        if ($this->tooMany) {
            return self::problem(429, ErrorCode::TOO_MANY, self::t($l, 'Te veel verzoeken; probeer het over een minuut opnieuw.'), ['Retry-After' => '60']);
        }

        $path = str_starts_with($request->url, self::BASE_URL . '/') ? substr($request->path(), strlen(self::API)) : '';

        // An image has an address of its own, signed: no key, as an <img>
        // sends none.
        if ($request->method === 'GET' && preg_match('#^/images/([^/]+)$#', $path, $m) === 1) {
            return $this->image(rawurldecode($m[1]), $request->query()['t'] ?? '');
        }

        $refused = $this->key($request, $l);
        if ($refused !== null) {
            return $refused;
        }

        if (!$this->active) {
            return self::problem(403, ErrorCode::ENDED, self::t($l, 'De toegang van dit team tot Help is beëindigd.'));
        }

        $member = null;
        $token = trim($request->header(Client::MEMBER_HEADER));
        if ($token !== '') {
            $session = $this->sessions[$token] ?? null;
            if ($session === null || $session['expires'] <= $this->now() || !isset($this->members[$session['member']])) {
                return self::problem(401, ErrorCode::SIGNED_OUT, self::t($l, 'Je bent niet meer ingelogd. Vraag een nieuwe code.'));
            }

            $member = $session['member'];
        }

        $routes = [
            ['GET', '#^/site$#', $this->siteAnswer(...)],
            ['GET', '#^/questions$#', $this->list(...)],
            ['POST', '#^/questions$#', $this->ask(...)],
            ['GET', '#^/questions/(\d+)$#', $this->question(...)],
            ['POST', '#^/questions/(\d+)/answers$#', $this->answer(...)],
            ['POST', '#^/questions/(\d+)/same$#', $this->same(...)],
            ['POST', '#^/questions/(\d+)/follow$#', $this->follow(...)],
            ['POST', '#^/questions/(\d+)/accept$#', $this->accept(...)],
            ['POST', '#^/questions/(\d+)/report$#', $this->report(...)],
            ['POST', '#^/questions/(\d+)/answers/([^/]+)/helpful$#', $this->helpful(...)],
            ['POST', '#^/members/code$#', $this->code(...)],
            ['POST', '#^/members/session$#', $this->signIn(...)],
            ['DELETE', '#^/members/session$#', $this->signOut(...)],
            ['GET', '#^/members/me$#', $this->me(...)],
            ['PUT', '#^/members/me$#', $this->setName(...)],
            ['POST', '#^/images$#', $this->upload(...)],
        ];

        foreach ($routes as [$method, $pattern, $handler]) {
            if ($request->method !== $method || preg_match($pattern, $path, $m) !== 1) {
                continue;
            }

            if ($this->failing) {
                return self::problem(500, ErrorCode::SERVER_ERROR, self::t($l, 'Er ging iets mis bij het verwerken (%s). Probeer het later opnieuw.', 'fake-' . ($this->next + 1)));
            }

            return $handler(new Call($request, $l, $member ?? '', $token, array_map(rawurldecode(...), array_slice($m, 1))));
        }

        return self::notFound($l);
    }

    /**
     * Lets a request in with a key of the team, as Help does: a public key
     * only from the team's sites, a secret key only from a server. A
     * refusal, or null.
     */
    private function key(Request $request, string $l): ?Response
    {
        $authorization = $request->header('Authorization');
        $key = str_starts_with($authorization, 'Bearer ') ? trim(substr($authorization, 7)) : '';
        $origin = $request->header('Origin');

        return match (true) {
            $key !== self::SECRET_KEY && $key !== self::PUBLIC_KEY => self::problem(401, ErrorCode::BAD_KEY,
                self::t($l, 'De sleutel klopt niet, of is ingetrokken. Stuur hem mee als Authorization: Bearer …')),
            $key === self::SECRET_KEY && $origin !== '' => self::problem(403, ErrorCode::SECRET_IN_BROWSER,
                self::t($l, 'Een geheime sleutel hoort op een server, nooit in een browser. Trek hem in en maak een nieuwe.')),
            $key === self::PUBLIC_KEY && !in_array($origin, $this->origins, true) => self::problem(403, ErrorCode::ORIGIN,
                self::t($l, 'Deze openbare sleutel werkt alleen vanaf de sites van het team. Zet de site erbij bij Instellingen › Op je eigen site.')),
            default => null,
        };
    }

    /**
     * The language of a request: lang, then Accept-Language, otherwise Dutch.
     */
    private static function language(Request $request): string
    {
        $lang = $request->query()['lang'] ?? '';
        if (preg_match('/^[a-z]{2,3}$/', $lang) === 1) {
            return $lang;
        }

        foreach (explode(',', $request->header('Accept-Language')) as $tag) {
            $primary = strtolower(trim(explode('-', explode(';', $tag)[0])[0]));
            if (preg_match('/^[a-z]{2,3}$/', $primary) === 1) {
                return $primary;
            }
        }

        return Language::DUTCH;
    }

    /** Help's messages in English and Italian, by the Dutch. */
    private const MESSAGES = [
        'Te veel verzoeken; probeer het over een minuut opnieuw.' => [
            'en' => 'Too many requests; try again in a minute.',
            'it' => 'Troppe richieste; riprova tra un minuto.',
        ],
        'De sleutel klopt niet, of is ingetrokken. Stuur hem mee als Authorization: Bearer …' => [
            'en' => 'The key is wrong, or revoked. Send it as Authorization: Bearer …',
            'it' => 'La chiave non è giusta, o è stata revocata. Inviala come Authorization: Bearer …',
        ],
        'Een geheime sleutel hoort op een server, nooit in een browser. Trek hem in en maak een nieuwe.' => [
            'en' => 'A secret key belongs on a server, never in a browser. Revoke it and make a new one.',
            'it' => 'Una chiave segreta va su un server, mai in un browser. Revocala e creane una nuova.',
        ],
        'Deze openbare sleutel werkt alleen vanaf de sites van het team. Zet de site erbij bij Instellingen › Op je eigen site.' => [
            'en' => "This public key only works from the team's sites. Add the site under Settings › On your own site.",
            'it' => 'Questa chiave pubblica funziona solo dai siti del team. Aggiungi il sito in Impostazioni › Sul tuo sito.',
        ],
        'De toegang van dit team tot Help is beëindigd.' => [
            'en' => "This team's access to Help has ended.",
            'it' => "L'accesso di questo team a Help è terminato.",
        ],
        'Je bent niet meer ingelogd. Vraag een nieuwe code.' => [
            'en' => 'You are no longer signed in. Ask for a new code.',
            'it' => 'Non sei più connesso. Chiedi un nuovo codice.',
        ],
        'Log eerst in met een code per mail; stuur de sessie mee als Help-Member.' => [
            'en' => 'Sign in first with a code by mail; send the session as Help-Member.',
            'it' => 'Accedi prima con un codice via email; invia la sessione come Help-Member.',
        ],
        'Er ging iets mis bij het verwerken (%s). Probeer het later opnieuw.' => [
            'en' => 'Something went wrong processing this (%s). Try again later.',
            'it' => "Qualcosa è andato storto nell'elaborazione (%s). Riprova più tardi.",
        ],
        'De gegevens zijn geen geldige JSON, of hebben velden die de API niet kent.' => [
            'en' => 'The data is not valid JSON, or has fields the API does not know.',
            'it' => "I dati non sono JSON valido, o hanno campi che l'API non conosce.",
        ],
        'Niet alles klopt; zie per veld.' => [
            'en' => 'Not everything is right; see each field.',
            'it' => 'Non è tutto giusto; vedi ogni campo.',
        ],
        'Deze vraag bestaat niet, of je mag hem niet zien.' => [
            'en' => 'This question does not exist, or you may not see it.',
            'it' => 'Questa domanda non esiste, o non puoi vederla.',
        ],
        'Dit mag je hier niet.' => ['en' => 'You may not do this here.', 'it' => 'Qui non puoi farlo.'],
        'Vul dit in.' => ['en' => 'Fill this in.', 'it' => 'Compila questo campo.'],
        'Hooguit %d tekens.' => ['en' => 'At most %d characters.', 'it' => 'Al massimo %d caratteri.'],
        'Minstens %d tekens: stel je vraag in een zin.' => [
            'en' => 'At least %d characters: ask your question in a sentence.',
            'it' => 'Almeno %d caratteri: fai la tua domanda in una frase.',
        ],
        'Kies een categorie uit de lijst.' => ['en' => 'Choose a category from the list.', 'it' => "Scegli una categoria dall'elenco."],
        'Hooguit %d tags.' => ['en' => 'At most %d tags.', 'it' => 'Al massimo %d tag.'],
        'Een e-mailadres zoals naam@bedrijf.nl.' => [
            'en' => 'An email address such as name@company.com.',
            'it' => 'Un indirizzo email come nome@azienda.it.',
        ],
        'Als dit adres klopt, staat er een code in je mail. Hij werkt een kwartier.' => [
            'en' => 'If this address is right, a code is in your mail. It works for a quarter of an hour.',
            'it' => "Se l'indirizzo è giusto, trovi un codice nella tua email. Vale un quarto d'ora.",
        ],
        'Er zijn al vijf codes naar dit adres gestuurd. Kijk in je mail, of probeer het over een uur opnieuw.' => [
            'en' => 'Five codes have already been sent to this address. Check your mail, or try again in an hour.',
            'it' => "Sono già stati inviati cinque codici a questo indirizzo. Controlla la posta, o riprova tra un'ora.",
        ],
        'Deze code klopt niet, of is verlopen. Kijk of je de laatste code gebruikt, of vraag een nieuwe.' => [
            'en' => 'This code is wrong or has expired. Check that you use the latest code, or ask for a new one.',
            'it' => "Questo codice non è corretto o è scaduto. Controlla di usare l'ultimo codice, oppure chiedine uno nuovo.",
        ],
        'Deze code klopt niet, of is verlopen.' => [
            'en' => 'This code is wrong, or has expired.',
            'it' => 'Questo codice non è giusto, o è scaduto.',
        ],
        'Deze Help heeft het grootste aantal leden van zijn pakket bereikt. Laat het team het weten via het contactadres.' => [
            'en' => 'This Help has reached the most members its package allows. Let the team know through the contact address.',
            'it' => "Questo Help ha raggiunto il numero massimo di membri del suo pacchetto. Avvisa il team tramite l'indirizzo di contatto.",
        ],
        'Een afbeelding mag hooguit %d MB zijn.' => [
            'en' => 'An image can be at most %d MB.',
            'it' => "Un'immagine può essere al massimo di %d MB.",
        ],
        'Kies een afbeelding: PNG, JPEG, WebP of GIF.' => [
            'en' => 'Choose an image: PNG, JPEG, WebP or GIF.',
            'it' => "Scegli un'immagine: PNG, JPEG, WebP o GIF.",
        ],
        'Je hebt al %d afbeeldingen die nog in geen vraag of antwoord staan. Plaats eerst je tekst.' => [
            'en' => 'You already have %d images that are in no question or answer yet. Post your text first.',
            'it' => 'Hai già %d immagini che non sono ancora in nessuna domanda o risposta. Pubblica prima il tuo testo.',
        ],
    ];

    /**
     * A message of Help in language $l.
     */
    private static function t(string $l, string $dutch, string|int ...$args): string
    {
        $format = self::MESSAGES[$dutch][$l] ?? $dutch;

        return $args === [] ? $format : sprintf($format, ...$args);
    }

    /**
     * An error of the API.
     *
     * @param array<string, string> $headers
     * @param array<string, string> $fields
     */
    private static function problem(int $status, ErrorCode $code, string $message, array $headers = [], array $fields = []): Response
    {
        return self::json($status, Json::object(['error' => $code->value, 'message' => $message], ['fields' => $fields]), $headers);
    }

    /**
     * What is wrong per field: `invalid`, with the message of a field ''
     * as its own message.
     *
     * @param array<string, string> $fields
     */
    private static function invalid(string $l, array $fields): Response
    {
        $message = $fields[''] ?? self::t($l, 'Niet alles klopt; zie per veld.');
        unset($fields['']);

        return self::problem(422, ErrorCode::INVALID, $message, fields: $fields);
    }

    private static function notFound(string $l): Response
    {
        return self::problem(404, ErrorCode::NOT_FOUND, self::t($l, 'Deze vraag bestaat niet, of je mag hem niet zien.'));
    }

    private static function forbidden(string $l): Response
    {
        return self::problem(403, ErrorCode::FORBIDDEN, self::t($l, 'Dit mag je hier niet.'));
    }

    /**
     * @param array<array-key, mixed>|\JsonSerializable $value
     * @param array<string, string>                     $headers
     */
    private static function json(int $status, array|\JsonSerializable $value, array $headers = []): Response
    {
        return new Response(
            $status,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'] + $headers,
            Json::encode($value) . "\n",
        );
    }

    private static function noContent(): Response
    {
        return new Response(204, ['Cache-Control' => 'no-store']);
    }

    /**
     * The body of a request as an object with only the fields in $types, each
     * of its type (string, or list of strings), or the refusal of a body
     * Help would not understand.
     *
     * @param array<string, 'string'|'strings'> $types
     *
     * @return array<string, string|list<string>>|Response
     */
    private static function body(Call $call, array $types): array|Response
    {
        $bad = self::problem(400, ErrorCode::BAD_JSON, self::t($call->l, 'De gegevens zijn geen geldige JSON, of hebben velden die de API niet kent.'));

        try {
            $data = json_decode($call->request->body ?? '', true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $bad;
        }

        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            return $bad;
        }

        $out = [];
        foreach ($data as $name => $value) {
            $type = $types[(string) $name] ?? null;
            if ($value === null) {
                continue;
            }

            if ($type === 'string' && is_string($value)) {
                $out[(string) $name] = $value;
            } elseif ($type === 'strings' && is_array($value) && array_is_list($value) && array_filter($value, 'is_string') === $value) {
                /** @var list<string> $value */
                $out[(string) $name] = $value;
            } else {
                return $bad;
            }
        }

        return $out;
    }

    /**
     * A string of a body.
     *
     * @param array<string, string|list<string>> $body
     */
    private static function text(array $body, string $name): string
    {
        $value = $body[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * Checks a text into $errors: filled in, at most $most characters. The
     * text without spaces around it.
     *
     * @param array<string, string> $errors
     */
    private static function checkText(array &$errors, string $l, string $field, string $text, int $most): string
    {
        $text = trim($text);

        if ($text === '') {
            $errors[$field] = self::t($l, 'Vul dit in.');
        } elseif (self::length($text) > $most) {
            $errors[$field] = self::t($l, 'Hooguit %d tekens.', $most);
        }

        return $text;
    }

    /**
     * How many characters $text has, without the mbstring extension.
     */
    private static function length(string $text): int
    {
        return (int) preg_match_all('/./us', $text);
    }

    /**
     * The first $most characters of $text.
     */
    private static function cut(string $text, int $most): string
    {
        return preg_match('/^.{0,' . $most . '}/us', $text, $m) === 1 ? $m[0] : '';
    }

    private function now(): DateTimeImmutable
    {
        return ($this->now)()->setTimezone(new DateTimeZone('UTC'));
    }

    private function id(string $prefix): string
    {
        return sprintf('%s_%d', $prefix, ++$this->next);
    }

    /**
     * Refuses a request without a member: `sign_in`; or null.
     */
    private static function needMember(Call $call): ?Response
    {
        return $call->member === '' ? self::problem(401, ErrorCode::SIGN_IN, self::t($call->l, 'Log eerst in met een code per mail; stuur de sessie mee als Help-Member.')) : null;
    }

    /**
     * The number of the question of a call, when the member (or visitor)
     * may see it; otherwise its refusal.
     */
    private function visible(Call $call): int|Response
    {
        $number = (int) ($call->args[0] ?? '0');
        $q = $this->questions[$number] ?? null;

        if ($q === null || (!$q->public && ($call->member === '' || $q->member !== $call->member))) {
            return self::notFound($call->l);
        }

        return $number;
    }

    /**
     * The key of who wrote a question or an answer, as a mark has it.
     */
    private static function keyOf(?string $member): string
    {
        return $member ?? 'team';
    }

    private function authorName(?string $member, string $name): string
    {
        return $member !== null && isset($this->members[$member]) ? $this->members[$member]['name'] : $name;
    }

    private function answerCount(int $number): int
    {
        return count(array_filter($this->answers, static fn (StoredAnswer $a): bool => $a->number === $number));
    }

    /**
     * $text as Help writes it in an address: small letters and figures
     * with dashes, without accents, at most $most characters.
     */
    private static function slug(string $text, int $most): string
    {
        $text = strtr(strtolower($text), [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        ]);

        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');

        return strlen($slug) > $most ? rtrim(substr($slug, 0, $most), '-') : $slug;
    }

    /**
     * The start of a text without its Markdown, on one line, at most 200
     * characters.
     */
    private static function excerpt(string $markdown): string
    {
        $text = (string) preg_replace('/!\[[^\]]*\]\([^)]*\)/', ' ', $markdown);
        $text = (string) preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $text);
        $text = (string) preg_replace('/[*_#>`~]+/', '', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if (self::length($text) > 200) {
            $cut = self::cut($text, 200);
            $space = strrpos($cut, ' ');
            if ($space !== false && self::length(substr($cut, 0, $space)) > 100) {
                $cut = substr($cut, 0, $space);
            }

            return rtrim($cut, ' ,.;:') . '…';
        }

        return $text;
    }

    /**
     * Safe HTML of a text: its paragraphs, bold, and its images at their
     * signed addresses.
     */
    private function html(string $markdown): string
    {
        $paragraphs = preg_split('/\n\s*\n/', trim($markdown)) ?: [];
        $html = '';

        foreach ($paragraphs as $paragraph) {
            $text = htmlspecialchars(trim($paragraph), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = (string) preg_replace_callback('/!\[([^\]]*)\]\(image:([A-Za-z0-9_]+)\)/', fn (array $m): string => isset($this->images[$m[2]])
                ? sprintf('<img src="%s" alt="%s">', htmlspecialchars($this->imageUrl($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $m[1])
                : $m[1], $text);
            $text = (string) preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
            $html .= '<p>' . str_replace("\n", "<br>\n", $text) . "</p>\n";
        }

        return $html;
    }

    private static function signature(string $id): string
    {
        return substr(hash_hmac('sha256', 'help-image' . $id, 'fake'), 0, 24);
    }

    private function imageUrl(string $id): string
    {
        return self::BASE_URL . '/images/' . rawurlencode($id) . '?t=' . self::signature($id);
    }

    /**
     * Gives the images of $key that $body names to question $number.
     */
    private function attachImages(int $number, string $key, string $body): void
    {
        preg_match_all('/\(image:([A-Za-z0-9_]+)\)/', $body, $m);

        foreach ($m[1] as $id) {
            $image = $this->images[$id] ?? null;
            if ($image !== null && $image['uploader'] === $key && $image['number'] === null) {
                $image['number'] = $number;
                $this->images[$id] = $image;
            }
        }
    }

    /**
     * The label of $slug among $labels, with how many questions have it.
     *
     * @param list<array{slug: string, name: string}> $labels
     */
    private function label(array $labels, string $slug, bool $count = true): ?Label
    {
        foreach ($labels as $label) {
            if ($label['slug'] !== $slug) {
                continue;
            }

            // Only public questions count: the team's site must not learn
            // how many private ones there are.
            $questions = 0;
            if ($count) {
                foreach (array_filter($this->questions, static fn (StoredQuestion $q): bool => $q->public) as $q) {
                    $questions += $labels === $this->categories ? (int) ($q->category === $slug) : (int) in_array($slug, $q->tags, true);
                }
            }

            return new Label($label['slug'], $label['name'], $questions);
        }

        return null;
    }

    /**
     * Question $number for the member $member ('' for a visitor).
     */
    private function summary(int $number, string $member): QuestionSummary
    {
        $q = $this->questions[$number];
        $ref = self::slug($q->title, 80);
        $ref = $ref === '' ? (string) $number : $number . '-' . $ref;
        $answers = $this->answerCount($number);
        $category = $q->category === '' ? null : $this->label($this->categories, $q->category, false);

        $tags = [];
        foreach ($q->tags as $slug) {
            $label = $this->label($this->tags, $slug, false);
            if ($label !== null) {
                $tags[] = new Tag($label->slug, $label->name);
            }
        }

        return new QuestionSummary(
            number: $number,
            ref: $ref,
            title: $q->title,
            excerpt: self::excerpt($q->body),
            language: $q->language,
            category: $category,
            tags: $tags,
            author: $this->authorName($q->member, $q->author),
            byTeam: $q->member === null,
            public: $q->public,
            pinned: $q->pinned,
            solved: $q->accepted !== null,
            answers: $answers,
            sameQuestion: count($q->same),
            views: $q->views,
            mine: $member !== '' && $q->member === $member,
            indexable: $q->public && $answers > 0,
            createdAt: $q->created,
            activityAt: $q->activity,
            url: $this->siteUrl === '' ? '' : $this->siteUrl . '/' . $ref,
        );
    }

    private function siteAnswer(Call $call): Response
    {
        $categories = [];
        foreach ($this->categories as $label) {
            $categories[] = $this->label($this->categories, $label['slug']) ?? new Label($label['slug'], $label['name']);
        }

        $tags = [];
        foreach ($this->tags as $label) {
            $tags[] = $this->label($this->tags, $label['slug']) ?? new Label($label['slug'], $label['name']);
        }

        return self::json(200, new Site(
            name: $this->name,
            intro: $this->intro,
            categories: $categories,
            tags: $tags,
            contactEmail: $this->contactEmail,
            url: $this->siteUrl,
        ));
    }

    private function list(Call $call): Response
    {
        $query = $call->request->query();
        $sort = ($query['sort'] ?? '') === '' ? 'new' : $query['sort'];

        if (!in_array($sort, ['new', 'popular', 'unanswered', 'solved'], true)) {
            return self::problem(422, ErrorCode::INVALID, self::t($call->l, 'Niet alles klopt; zie per veld.'), fields: ['sort' => 'new, popular, unanswered, solved']);
        }

        $page = (int) ($query['page'] ?? '1');
        $page = $page < 1 ? 1 : $page;

        $mine = in_array($query['mine'] ?? '', ['1', 'true'], true);
        if ($mine && ($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $words = array_filter(explode(' ', strtolower(trim($query['q'] ?? ''))));
        $category = $query['category'] ?? '';
        $tag = $query['tag'] ?? '';
        $member = $call->member;

        $numbers = array_filter(array_keys($this->questions), function (int $n) use ($member, $words, $category, $tag, $mine, $sort): bool {
            $q = $this->questions[$n];
            $text = strtolower($q->title . ' ' . $q->body);

            return ($q->public || ($member !== '' && $q->member === $member))
                && array_filter($words, static fn (string $w): bool => !str_contains($text, $w)) === []
                && ($category === '' || $q->category === $category)
                && ($tag === '' || in_array($tag, $q->tags, true))
                && (!$mine || $q->member === $member)
                && ($sort !== 'unanswered' || $this->answerCount($n) === 0)
                && ($sort !== 'solved' || $q->accepted !== null);
        });

        $score = fn (int $n): int => count($this->questions[$n]->same) * 3 + $this->answerCount($n) * 2 + intdiv($this->questions[$n]->views, 10);

        usort($numbers, fn (int $a, int $b): int => match ($sort) {
            'popular' => [$score($b), $this->questions[$b]->activity] <=> [$score($a), $this->questions[$a]->activity],
            'solved' => $this->questions[$b]->activity <=> $this->questions[$a]->activity,
            default => $this->questions[$b]->created <=> $this->questions[$a]->created,
        });

        $slice = array_slice($numbers, ($page - 1) * self::PAGE, self::PAGE + 1);
        $more = count($slice) > self::PAGE;
        $slice = array_slice($slice, 0, self::PAGE);

        // The first page of new without a search or filter has the pinned
        // questions apart, and not twice.
        $plain = $page === 1 && $words === [] && $category === '' && $tag === '' && !$mine && $sort === 'new';
        $pinned = [];
        if ($plain) {
            $pinned = array_values(array_filter($numbers, fn (int $n): bool => $this->questions[$n]->pinned));
            $pinned = array_slice($pinned, 0, 5);
            $slice = array_values(array_filter($slice, fn (int $n): bool => !$this->questions[$n]->pinned));
        }

        return self::json(200, new QuestionList(
            questions: array_map(fn (int $n): QuestionSummary => $this->summary($n, $member), $slice),
            pinned: array_map(fn (int $n): QuestionSummary => $this->summary($n, $member), $pinned),
            page: $page,
            more: $more,
        ));
    }

    private function question(Call $call): Response
    {
        $number = $this->visible($call);
        if ($number instanceof Response) {
            return $number;
        }

        $query = $call->request->query();
        $q = $this->questions[$number];
        $member = $call->member;
        $key = $member === '' ? '' : $member;
        $mine = $key !== '' && $q->member === $key;

        if (!$mine && ($query['count'] ?? '') !== '0') {
            $this->questions[$number]->views++;
            $q = $this->questions[$number];
        }

        $answers = array_filter($this->answers, static fn (StoredAnswer $a): bool => $a->number === $number);
        $ids = array_keys($answers);
        $newest = ($query['answers'] ?? '') === 'newest';
        $order = array_flip($ids);

        usort($ids, static function (string $a, string $b) use ($answers, $q, $newest, $order): int {
            return match (true) {
                $a === $q->accepted => -1,
                $b === $q->accepted => 1,
                $newest => [$answers[$b]->created, $order[$b]] <=> [$answers[$a]->created, $order[$a]],
                default => [count($answers[$b]->helpful), $answers[$a]->created, $order[$a]] <=> [count($answers[$a]->helpful), $answers[$b]->created, $order[$b]],
            };
        });

        $replies = array_map(fn (string $id): Answer => new Answer(
            id: $id,
            author: $this->authorName($answers[$id]->member, $answers[$id]->author),
            byTeam: $answers[$id]->member === null,
            body: $answers[$id]->body,
            html: $this->html($answers[$id]->body),
            accepted: $q->accepted === $id,
            helpful: count($answers[$id]->helpful),
            mine: $key !== '' && $answers[$id]->member === $key,
            helpfulByMe: $key !== '' && in_array($key, $answers[$id]->helpful, true),
            createdAt: $answers[$id]->created,
        ), $ids);

        $images = [];
        foreach ($this->images as $id => $image) {
            if ($image['number'] === $number) {
                $images[] = new ImageRef($id, $this->imageUrl($id), $image['width'], $image['height']);
            }
        }

        return self::json(200, Question::of(
            $this->summary($number, $member),
            body: $q->body,
            html: $this->html($q->body),
            images: $images,
            replies: $replies,
            marks: new Marks(in_array($key, $q->same, true), in_array($key, $q->follows, true)),
            can: new Can(answer: $key !== '' && ($q->public || $mine), accept: $mine, mark: $key !== ''),
        ));
    }

    private function ask(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $body = self::body($call, ['title' => 'string', 'body' => 'string', 'category' => 'string', 'tags' => 'strings']);
        if ($body instanceof Response) {
            return $body;
        }

        $l = $call->l;
        $errors = [];

        $title = self::checkText($errors, $l, 'title', self::text($body, 'title'), 200);
        if (!isset($errors['title']) && self::length($title) < 10) {
            $errors['title'] = self::t($l, 'Minstens %d tekens: stel je vraag in een zin.', 10);
        }

        $text = self::checkText($errors, $l, 'body', self::text($body, 'body'), 20000);

        $category = self::text($body, 'category');
        if ($category !== '' && $this->label($this->categories, $category, false) === null) {
            $errors['category'] = self::t($l, 'Kies een categorie uit de lijst.');
        }

        $tags = [];
        foreach (is_array($body['tags'] ?? null) ? $body['tags'] : [] as $slug) {
            if ($this->label($this->tags, $slug, false) !== null && !in_array($slug, $tags, true)) {
                $tags[] = $slug;
            }
        }

        if (count($tags) > 5) {
            $errors['tags'] = self::t($l, 'Hooguit %d tags.', 5);
        }

        if ($errors !== []) {
            return self::invalid($l, $errors);
        }

        $number = $this->questions === [] ? 1 : max(array_keys($this->questions)) + 1;
        $now = $this->now();

        $this->questions[$number] = new StoredQuestion($title, $text, $now, $call->member, public: false, category: $category, tags: $tags, language: $l);

        $this->attachImages($number, $call->member, $text);

        return self::json(201, $this->summary($number, $call->member));
    }

    private function answer(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $number = $this->visible($call);
        if ($number instanceof Response) {
            return $number;
        }

        $body = self::body($call, ['body' => 'string']);
        if ($body instanceof Response) {
            return $body;
        }

        $q = $this->questions[$number];
        if (!$q->public && $q->member !== $call->member) {
            return self::forbidden($call->l);
        }

        $errors = [];
        $text = self::checkText($errors, $call->l, 'body', self::text($body, 'body'), 20000);
        if ($errors !== []) {
            return self::invalid($call->l, $errors);
        }

        $id = $this->id('ans');
        $now = $this->now();

        $this->answers[$id] = new StoredAnswer($number, $text, $call->member, '', $now);
        $this->questions[$number]->activity = $now;

        if (!in_array($call->member, $this->questions[$number]->follows, true)) {
            $this->questions[$number]->follows[] = $call->member;
        }

        $this->attachImages($number, $call->member, $text);

        return self::json(201, new AnswerResult($id, $now));
    }

    /**
     * $list with $key in it, or out of it again; and whether it is in now.
     *
     * @param list<string> $list
     *
     * @return array{list<string>, bool}
     */
    private static function toggle(array $list, string $key): array
    {
        if (in_array($key, $list, true)) {
            return [array_values(array_diff($list, [$key])), false];
        }

        return [[...$list, $key], true];
    }

    private static function toggled(bool $on): Response
    {
        return self::json(200, ['on' => $on]);
    }

    private function same(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $number = $this->visible($call);
        if ($number instanceof Response) {
            return $number;
        }

        $q = $this->questions[$number];
        if (self::keyOf($q->member) === $call->member) {
            return self::forbidden($call->l);
        }

        [$same, $on] = self::toggle($q->same, $call->member);
        $this->questions[$number]->same = $same;

        if ($on && !in_array($call->member, $q->follows, true)) {
            $this->questions[$number]->follows[] = $call->member;
        }

        return self::toggled($on);
    }

    private function follow(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $number = $this->visible($call);
        if ($number instanceof Response) {
            return $number;
        }

        [$follows, $on] = self::toggle($this->questions[$number]->follows, $call->member);
        $this->questions[$number]->follows = $follows;

        return self::toggled($on);
    }

    private function helpful(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $number = $this->visible($call);
        if ($number instanceof Response) {
            return $number;
        }

        $id = $call->args[1] ?? '';
        $answer = $this->answers[$id] ?? null;
        if ($answer === null || $answer->number !== $number) {
            return self::notFound($call->l);
        }

        if (self::keyOf($answer->member) === $call->member) {
            return self::forbidden($call->l);
        }

        [$helpful, $on] = self::toggle($answer->helpful, $call->member);
        $this->answers[$id]->helpful = $helpful;

        return self::toggled($on);
    }

    private function accept(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $number = $this->visible($call);
        if ($number instanceof Response) {
            return $number;
        }

        $body = self::body($call, ['answer' => 'string']);
        if ($body instanceof Response) {
            return $body;
        }

        $q = $this->questions[$number];
        if ($q->member !== $call->member) {
            return self::forbidden($call->l);
        }

        $id = self::text($body, 'answer');
        if (($this->answers[$id]->number ?? null) !== $number) {
            return self::notFound($call->l);
        }

        $was = $q->accepted === $id;
        $this->questions[$number]->accepted = $was ? null : $id;
        $this->questions[$number]->activity = $this->now();

        return self::toggled(!$was);
    }

    private function report(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $number = $this->visible($call);
        if ($number instanceof Response) {
            return $number;
        }

        $body = self::body($call, ['answer' => 'string', 'reason' => 'string']);
        if ($body instanceof Response) {
            return $body;
        }

        $errors = [];
        $reason = self::checkText($errors, $call->l, 'reason', self::text($body, 'reason'), 500);
        if ($errors !== []) {
            return self::invalid($call->l, $errors);
        }

        $answer = self::text($body, 'answer');
        if ($answer !== '' && ($this->answers[$answer]->number ?? null) !== $number) {
            return self::notFound($call->l);
        }

        $this->reports[] = ['number' => $number, 'answer' => $answer, 'reporter' => $call->member, 'reason' => $reason];

        return self::noContent();
    }

    /**
     * An address as Help keeps it, or null when it is none.
     */
    private static function email(string $email): ?string
    {
        $email = strtolower(trim($email));

        return $email !== '' && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    private function code(Call $call): Response
    {
        $body = self::body($call, ['email' => 'string']);
        if ($body instanceof Response) {
            return $body;
        }

        $email = self::email(self::text($body, 'email'));
        if ($email === null) {
            return self::invalid($call->l, ['email' => self::t($call->l, 'Een e-mailadres zoals naam@bedrijf.nl.')]);
        }

        $now = $this->now();
        $hourAgo = $now->sub(new DateInterval('PT1H'));
        $recent = array_filter($this->codes[$email] ?? [], static fn (array $c): bool => $c['created'] > $hourAgo);

        if (count($recent) >= self::CODES_PER_HOUR) {
            return self::problem(429, ErrorCode::TOO_MANY, self::t($call->l, 'Er zijn al vijf codes naar dit adres gestuurd. Kijk in je mail, of probeer het over een uur opnieuw.'), ['Retry-After' => '3600']);
        }

        // A new code: the one before it stops working.
        $codes = array_map(static fn (array $c): array => ['used' => true] + $c, $this->codes[$email] ?? []);
        $codes[] = [
            'code' => sprintf('%06d', random_int(0, 999_999)),
            'created' => $now,
            'expires' => $now->add(new DateInterval('PT15M')),
            'attempts' => 0,
            'used' => false,
        ];
        $this->codes[$email] = $codes;

        return self::json(202, ['message' => self::t($call->l, 'Als dit adres klopt, staat er een code in je mail. Hij werkt een kwartier.')]);
    }

    private function memberByEmail(string $email): ?string
    {
        foreach ($this->members as $id => $member) {
            if ($member['email'] === $email) {
                return $id;
            }
        }

        return null;
    }

    private function newMember(string $email): string
    {
        $id = $this->id('mem');
        $at = strpos($email, '@');
        $this->members[$id] = ['email' => $email, 'name' => self::cut($at === false || $at === 0 ? $email : substr($email, 0, $at), 80)];

        return $id;
    }

    private function openSession(string $member): string
    {
        $token = bin2hex(random_bytes(24));
        // To the second, as Help gives it.
        $expires = (new DateTimeImmutable('@' . $this->now()->getTimestamp()))->add(new DateInterval('P30D'));
        $this->sessions[$token] = ['member' => $member, 'expires' => $expires];

        return $token;
    }

    private function signIn(Call $call): Response
    {
        $body = self::body($call, ['email' => 'string', 'code' => 'string']);
        if ($body instanceof Response) {
            return $body;
        }

        $l = $call->l;
        $wrong = self::problem(422, ErrorCode::CODE, self::t($l, 'Deze code klopt niet, of is verlopen. Kijk of je de laatste code gebruikt, of vraag een nieuwe.'),
            fields: ['code' => self::t($l, 'Deze code klopt niet, of is verlopen.')]);

        $email = self::email(self::text($body, 'email'));
        $code = (string) preg_replace('/\D/', '', self::text($body, 'code'));
        if ($email === null || strlen($code) !== 6) {
            return $wrong;
        }

        $codes = $this->codes[$email] ?? [];
        $i = array_key_last($codes);
        if ($i === null || $codes[$i]['used'] || $codes[$i]['expires'] <= $this->now() || $codes[$i]['attempts'] >= self::CODE_TRIES) {
            return $wrong;
        }

        if (!hash_equals($codes[$i]['code'], $code)) {
            $codes[$i]['attempts']++;
            $this->codes[$email] = $codes;

            return $wrong;
        }

        $codes[$i]['used'] = true;
        $this->codes[$email] = $codes;

        $id = $this->memberByEmail($email);
        $new = $id === null;
        if ($id === null) {
            if ($this->membersLimit > 0 && count($this->members) >= $this->membersLimit) {
                return self::problem(403, ErrorCode::MEMBERS_LIMIT, self::t($l, 'Deze Help heeft het grootste aantal leden van zijn pakket bereikt. Laat het team het weten via het contactadres.'));
            }

            $id = $this->newMember($email);
        }

        $token = $this->openSession($id);
        $member = $this->members[$id];

        return self::json(201, new Session($token, $this->sessions[$token]['expires'], $new, new Member($member['name'], $member['email'])));
    }

    private function signOut(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        unset($this->sessions[$call->token]);

        return self::noContent();
    }

    private function me(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $member = $this->members[$call->member];

        return self::json(200, new Member($member['name'], $member['email']));
    }

    private function setName(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $body = self::body($call, ['name' => 'string']);
        if ($body instanceof Response) {
            return $body;
        }

        $errors = [];
        $name = self::checkText($errors, $call->l, 'name', self::text($body, 'name'), 80);
        if ($errors !== []) {
            return self::invalid($call->l, $errors);
        }

        $member = $this->members[$call->member];
        $member['name'] = $name;
        $this->members[$call->member] = $member;

        return self::json(200, new Member($name, $member['email']));
    }

    private function upload(Call $call): Response
    {
        if (($refused = self::needMember($call)) !== null) {
            return $refused;
        }

        $l = $call->l;
        $data = $call->request->body ?? '';

        if (strlen($data) > self::MAX_IMAGE_BYTES) {
            return self::problem(413, ErrorCode::TOO_LARGE, self::t($l, 'Een afbeelding mag hooguit %d MB zijn.', self::MAX_IMAGE_BYTES >> 20));
        }

        $types = [IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];
        $size = $data === '' ? false : @getimagesizefromstring($data);
        if ($size === false || !isset($types[$size[2]])) {
            return self::invalid($l, ['image' => self::t($l, 'Kies een afbeelding: PNG, JPEG, WebP of GIF.')]);
        }

        $pending = array_filter($this->images, static fn (array $i): bool => $i['uploader'] === $call->member && $i['number'] === null);
        if (count($pending) >= self::MAX_PENDING) {
            return self::invalid($l, ['image' => self::t($l, 'Je hebt al %d afbeeldingen die nog in geen vraag of antwoord staan. Plaats eerst je tekst.', self::MAX_PENDING)]);
        }

        $name = self::imageName($call->request->query()['name'] ?? '');
        $id = $this->id('img');

        $this->images[$id] = [
            'name' => $name, 'type' => $types[$size[2]], 'data' => $data, 'width' => $size[0], 'height' => $size[1],
            'uploader' => $call->member, 'number' => null,
        ];

        return self::json(201, new Image($id, $name, $this->imageUrl($id), '![' . $name . '](image:' . $id . ')'));
    }

    /**
     * The name of an image for its Markdown, as Help makes it of a file's.
     */
    private static function imageName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $dot = strrpos($name, '.');
        if ($dot !== false && $dot > 0) {
            $name = substr($name, 0, $dot);
        }

        $name = str_replace(['[', ']', '(', ')', '\\', '*', '_', '`'], ' ', $name);
        $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name);
        $name = self::cut(trim((string) preg_replace('/\s+/u', ' ', $name)), 80);

        return $name === '' || $name === '.' ? 'afbeelding' : $name;
    }

    /**
     * An image at its signed address, or 404.
     */
    private function image(string $id, string $signature): Response
    {
        $image = $this->images[$id] ?? null;
        if ($image === null || !hash_equals(self::signature($id), $signature)) {
            return new Response(404);
        }

        return new Response(200, ['Content-Type' => $image['type'], 'Content-Disposition' => 'inline'], $image['data']);
    }
}

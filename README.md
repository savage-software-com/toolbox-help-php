# toolbox-help-php

The PHP client of the **API of Help**, the questions and answers of the
Savage Software Toolbox. With it a team's own site shows its Help: the
questions and their answers, searching and filtering, and its customers
asking, answering and marking, signed in with a code by mail.

```sh
composer config repositories.toolbox-help vcs https://github.com/savage-software-com/toolbox-help-php
composer require savage-software/toolbox-help
```

The first line tells Composer where the package is; it fetches it from
GitHub.

It needs PHP 8.1 or newer with the `curl` and `json` extensions, and
nothing else. Clients for Go and JavaScript follow the same contract:
toolbox-help-go and toolbox-help-js.

## Keys

A team makes its keys in Help (Settings › On your own site). Help shows a
key once.

| Key | Begins with | Where | May |
| --- | --- | --- | --- |
| secret | `help_sk_` | on a server, never in a browser | everything the API does |
| public | `help_pk_` | in a browser, only from the team's own sites | the same, for the visitor at that browser |

This client runs on a server, so give it the **secret key**, from the
environment, never from code. Help refuses a secret key that comes from a
browser; revoke such a key at once. A public key works only from a browser
on one of the team's sites, so from this client it is refused (`origin`).

No key sees a private question: only its asker does, signed in.

## Questions

```php
use SavageSoftware\Help\Client;
use SavageSoftware\Help\ListQuery;
use SavageSoftware\Help\QuestionQuery;

$help = new Client(getenv('HELP_SECRET_KEY'));

// The Help: its name, introduction, categories and tags.
$site = $help->site();
foreach ($site->categories as $category) {
    echo $category->name, ' (', $category->questions, ")\n";
}

// A page of questions: 20 at a time, the newest first. The first page of
// new without a search or filter has the pinned questions apart.
$list = $help->questions(new ListQuery(sort: ListQuery::SOLVED, query: 'lader', category: 'reparatie', page: 1));
foreach ($list->questions as $question) {
    echo $question->number, ' ', $question->title, ' ', $question->answers, "\n";
}

// A question with its answers, the accepted one first. A page the server
// renders again need not count as a view.
$question = $help->question(12, new QuestionQuery(noCount: true));
echo $question->html;                    // safe HTML, images at signed addresses
foreach ($question->replies as $answer) {
    echo $answer->author, $answer->accepted ? ' ✓' : '', "\n", $answer->html;
}
```

`$question->ref` (`12-how-do-i-…`) is the question in an address;
`$question->indexable` says whether a search engine may have it (public,
with an answer); anything else is `noindex`.

## Members

A visitor who asks, answers or marks signs in with a code by mail, and is
a member from then on. The session goes in the `Help-Member` header, never
in an address; the client does that for you.

```php
use SavageSoftware\Help\NewQuestion;

// The code: the answer is the same whether the address is a member's or not.
echo $help->requestCode($email, 'it');

// The code from the mail: keep the session with the visitor, like a password.
$session = $help->signIn($email, $code);
if ($session->new) {
    $help->setName('Lars Mol', $session->session); // they choose a name
}

// Every call of the member takes the session before the language, or
// a copy of the client has it.
$member = $help->withSession($session->session);

$asked = $member->ask(new NewQuestion(title: 'Mijn e-bike laadt niet op', body: 'Sinds gisteren …', category: 'reparatie'));
$member->answer(12, 'Bij mij was het de zekering.');
$member->toggleSame(12);              // «I have the same question», on or off
$member->toggleFollow(12);            // follow it, or no longer
$member->toggleHelpful(12, $answerId);
$member->accept($asked->number, $answerId); // the asker only
$member->report(12, '', 'Reclame.');  // the question, or one of its answers
$member->signOut();
```

A question the member asks is private: only they and the team see it,
until the team makes it public. `$question->can` says what the visitor may
do with a question (answer, accept, mark): show only those buttons.

A call for a member without a session throws a `NoSessionException` and
sends nothing.

## Visitors

Help limits a team's secret key to 300 requests a minute, 30 of them
changes, for the whole site. Say for whom the calls are, and one visitor
cannot use that up for everyone: they then have 100 a minute of their own,
10 of them changes.

```php
$help = $help->withVisitor($_SERVER['REMOTE_ADDR']);
```

Give the address of the connection, or the one your own proxy saw; never a
header a visitor can write themselves, such as `X-Forwarded-For` as it came
in.

## Images

```php
$image = $member->uploadImage('lader.png', 'image/png', file_get_contents($path));
$body = "Zie de foto:\n\n" . $image->markdown; // ![lader](image:…)
```

PNG, JPEG, WebP or GIF, up to 10 MB. Until the text with it is sent, only
the member sees it. The addresses of images are signed and end: a day, an
hour or two for a private question's; ask the question again for new ones.

## Languages

Every call takes the language as its last argument: any language of the
team, such as `da` (chosen at Account › Team › Talen). Without it, the call
uses the client's own language (`new Client($key, language: 'it')`, or
`$help->withLanguage('it')` for a copy). The client sends it as `lang` and
as `Accept-Language`. Questions and the names of categories and tags come
in it when the team has it, otherwise in the team's main language, and a
question is asked in it; Help's own messages are in `nl`, `en` or `it`,
otherwise Dutch.

Times are `DateTimeImmutable` in UTC.

## Errors

Everything the client throws is a `HelpException`:

- `ApiException`: the API refused the request. It has the HTTP `$status`,
  an `$errorCode` to act on (an `ErrorCode`, or null for an answer that
  was no error of the API), `$fields` and `$retryAfter`. `getMessage()` is
  a sentence for the visitor, in the language asked; `$e->is(ErrorCode::INVALID)`
  checks the code, `$e->isSignedOut()` whether to sign in (again).
- `TransportException`: no answer (the network, a time-out).
- `UnexpectedResponseException`: an answer that is not what the contract
  says.
- `InvalidKeyException`: the key is no key of a team.
- `NoSessionException`: a call for a member without a session; nothing
  was sent.

| `ErrorCode` | Status | What |
| --- | --- | --- |
| `BAD_KEY` | 401 | no key, or a wrong or revoked one |
| `SECRET_IN_BROWSER` | 403 | a secret key from a browser: revoke it |
| `ORIGIN` | 403 | a public key from a site not of the team, or from a server |
| `ENDED` | 403 | the team's access to Help has ended |
| `SIGN_IN` | 401 | the call is for a member: send the session |
| `SIGNED_OUT` | 401 | the session ended: sign in again |
| `BAD_JSON` | 400 | Help did not understand the request |
| `INVALID` | 422 | `$fields` per field: title, body, category, tags, email, name, reason, image |
| `CODE` | 422 | the code is wrong, expired or used |
| `MEMBERS_LIMIT` | 403 | the Help has as many members as its package allows |
| `NOT_FOUND` | 404 | no such question or answer, or not one the visitor may see |
| `FORBIDDEN` | 403 | the visitor may see it, but not do this |
| `TOO_LARGE` | 413 | the image is larger than 10 MB |
| `BAD_IMAGE` | 400 | the image did not arrive whole |
| `TOO_MANY` | 429 | too many requests, or codes; wait `$retryAfter` seconds |
| `SERVER_ERROR` | 500 | Help could not do it now; the message holds a request ID |

## Your own HTTP client

The client sends its requests through a `Transport`: `CurlTransport` by
default (certificates checked, no redirects followed, 30 seconds). Give it
another one to change the time-out, or to send with your own HTTP client:

```php
use SavageSoftware\Help\Http\CurlTransport;

$help = new Client($key, transport: new CurlTransport(timeout: 10));
```

A `Transport` has one method, `send(Request): Response`, which gives every
answer as it came, also one with a status of 400 or more.

## Testing a site

`Testing\FakeHelp` is a Help in memory, given to the client as its
transport: the Help of a bicycle shop with two categories, two tags, two
members (Anna and Bram) and four questions — a pinned one of the team, one
solved by the team's answer, one without answers, and a private one of
Anna. It does what Help does, with Help's messages in nl, en and it:

```php
use SavageSoftware\Help\Testing\FakeHelp;

$fake = new FakeHelp();
$help = $fake->client(); // or new Client(FakeHelp::SECRET_KEY, FakeHelp::BASE_URL, $fake)

$help->requestCode('lars@example.test');
$session = $help->signIn('lars@example.test', $fake->lastCode('lars@example.test'));

$anna = $fake->client(session: $fake->session('anna@example.test')); // signed in at once
```

Change its public properties (`$name`, `$intro`, `$contactEmail`,
`$siteUrl`, `$categories`, `$tags`, `$now`, `$origins`, `$membersLimit`,
and `$active`, `$tooMany`, `$failing` for the refusals) to test other
cases; `setPublic()` does what the team does, `reports()` gives what was
reported.

## The contract

`openapi.json` is the contract of the API (OpenAPI 3.1). It is the same
file as Help's own, and this client's tests check that:

- it is Help's, byte for byte, when a checkout of Help is beside this one;
- every class follows it, field for field, required or not;
- every operation has a method, which takes a language, and the session
  when the operation is for a member;
- every request the client sends (its body, query and headers), and every
  answer it gets from `FakeHelp`, holds to it.

Changes that would break a client come in `/api/v2`. Until the client
reaches v1.0.0, its own API may still change in a minor version.

## Conformance

`bin/conformance.php` runs the scenario every client of the Help API runs
against a real Help (Go, JS and PHP alike): the Help in Italian, the first
solved question, asking a question with a member's session, finding it
among the member's own, not finding it without the session (`not_found`),
a title too short (`invalid`), and a wrong key (`bad_key`). It prints one
JSON object, and exits 1 with the reason on stderr when a step does not
go:

```sh
HELP_API=http://localhost:9960/api/v1 \
HELP_KEY=help_sk_… \
HELP_SESSION=… \
HELP_TITLE='Conformance php: does it work?' \
php bin/conformance.php
```

```json
{"client":"php","site":"Fietsen Mol","solved":"2-mijn-e-bike-laadt-niet-meer-op","accepted":true,"private":true,"mine":true,"hidden":"not_found","invalid":"Non è tutto giusto; vedi ogni campo.","bad_key":"bad_key"}
```

## Development

```sh
composer install
composer check      # composer validate, PHPStan at its highest level, the tests
```

## Licence

MIT, see [LICENSE](LICENSE).

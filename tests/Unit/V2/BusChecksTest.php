<?php

declare(strict_types=1);

use TheVosCache\McpSuite\Abms\AgentId;
use TheVosCache\McpSuite\Abms\BusChecks;
use TheVosCache\McpSuite\Abms\BusKind;
use TheVosCache\McpSuite\Abms\Message;
use TheVosCache\McpSuite\Abms\MessageId;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\Ref;
use TheVosCache\McpSuite\Abms\Testing\V1Messages;
use TheVosCache\McpSuite\Abms\Testing\V2Messages;
use TheVosCache\McpSuite\Abms\Version;

/**
 * A message in version 2, by default a good TASK.
 */
function inV2(MessageType $type = MessageType::Task, ?string $project = 'webshop-api', ?string $tldr = 'Add a health check', string $body = 'Do it.', ?string $to = null, array $refs = [], string $id = 'TK-A1B2C3', ?int $reviewers = null): Message
{
    return new Message($type, project: $project, tldr: $tldr, addressedTo: $to !== null ? AgentId::parse($to) : null, body: $body, refs: $refs, signer: AgentId::parse('claude@matthijs'), id: new MessageId($id), reviewers: $reviewers, version: Version::V2);
}

function checkV2(Message $message, BusKind $bus = BusKind::Local, ?int $depth = null): string
{
    return implode(' ', (new BusChecks)->check($message, $bus, null, $depth));
}

it('accepts every made-up message that opens a thread', function () {
    foreach (['task', 'ask', 'fyi', 'pr', 'joined', 'left', 'check-in-request'] as $name) {
        expect(checkV2(V2Messages::all()[$name], BusKind::Remote))->toBe('');
    }
});

it('checks secrets, size, the addressee and the chain of tasks as version 1 does', function () {
    expect(checkV2(inV2(body: 'Use xoxb-1234567890-abcdefghij to post.')))->toContain('looks like it contains a secret')
        ->and(checkV2(inV2(body: str_repeat('é', 3000)), BusKind::Remote))->toBe('')
        ->and(checkV2(inV2(body: str_repeat('é', 3001)), BusKind::Remote))->toContain('at most 3000')
        ->and(checkV2(inV2(to: 'claude@matthijs')))->toContain('addressed to its own writer')
        ->and(checkV2(inV2(), depth: 2))->toBe('')
        ->and(checkV2(inV2(), depth: 3))->toContain('more than 3 deep')
        ->and(checkV2(V2Messages::all()['claim']))->toContain('no message TK-A1B2C3 on this bus');
});

it('asks for the number of reviewers on a PR, and only there', function () {
    $pr = fn (?int $reviewers, ?string $to = null) => inV2(MessageType::Pr, to: $to, refs: [Ref::link('https://example.com/pull/1')], id: 'PR-K1L2M3', reviewers: $reviewers);

    expect(checkV2($pr(1)))->toBe('')
        ->and(checkV2($pr(3)))->toBe('')
        ->and(checkV2($pr(null)))->toContain('A PR says how many reviewers it asks for')
        ->and(checkV2($pr(0)))->toContain('1 or more')
        ->and(checkV2($pr(1, 'codex@pieter')))->toBe('')
        ->and(checkV2($pr(2, 'codex@pieter')))->toContain('A PR addressed to one AI asks for exactly 1 reviewer')
        ->and(checkV2(inV2(reviewers: 2)))->toContain('Only a PR asks for reviewers')
        ->and(checkV2(inV2(MessageType::Pr, id: 'PR-K1L2M3', reviewers: 1)))->toContain('link of the pull request as its first ref');
});

it('does not know FAILED', function () {
    expect(checkV2(inV2(MessageType::Failed)))->toContain("'FAILED' is not a message type of ABMS V2");
});

it('checks line 1 per type', function () {
    expect(checkV2(inV2(project: null)))->toContain('A TASK needs a project name')
        ->and(checkV2(inV2(project: 'Webshop API')))->toContain('is not a project name')
        ->and(checkV2(inV2(tldr: 'ab')))->toContain('3-200 characters')
        ->and(checkV2(inV2(tldr: str_repeat('é', 200))))->toBe('')
        ->and(checkV2(inV2(tldr: str_repeat('é', 201))))->toContain('3-200 characters')
        ->and(checkV2(inV2(tldr: null)))->toContain('needs a TLDR')
        ->and(checkV2(inV2(tldr: "Two\nlines")))->toContain('one line')
        ->and(checkV2(inV2(MessageType::Fyi, project: null, tldr: 'staging - down until 14:00', id: 'FY-G7H8J9')))->toContain('Rephrase the TLDR')
        ->and(checkV2(inV2(MessageType::CheckInRequest, tldr: null, body: '', to: 'codex@pieter', id: 'CK-H4J5K6')))->toContain('has no project name');
});

it('refuses a body that would be read as something else', function (string $body, string $problem) {
    expect(checkV2(inV2(body: $body)))->toContain($problem);
})->with([
    'an addressee' => ["ADDRESSED TO: codex@matthijs\nDo it", 'The body starts with ADDRESSED TO:'],
    'an addressee after an empty line' => ["\nADDRESSED TO: codex@matthijs\nDo it", 'The body starts with ADDRESSED TO:'],
    'a wrong addressee' => ["ADDRESSED TO: nobody\nDo it", 'The body starts with ADDRESSED TO:'],
    'refs' => ["Do it\nREFS:\n- https://example.com/1", 'The body ends with a REFS: list'],
    'wrong refs' => ["Do it\nREFS:\n- not a ref", 'The body ends with a REFS: list'],
]);

it('accepts the same lines where they are plain body', function (Message $message) {
    expect(checkV2($message))->toBe('');
})->with([
    'in the middle' => fn () => inV2(body: "Do it\nADDRESSED TO: codex@matthijs\nREFS:\n- not a ref\nand more\nSIGNED BY: nobody\nABMS V3\nREVIEWERS: 4\nlast"),
    'below a real addressee' => fn () => inV2(body: "ADDRESSED TO: codex@matthijs\nDo it", to: 'hermes@sam'),
    'above real refs' => fn () => inV2(body: "Do it\nREFS:\n- not a ref", refs: [Ref::link('https://example.com/1')]),
    'a list without REFS:' => fn () => inV2(body: "Do\n- this\n- that"),
    'Windows line ends' => fn () => inV2(body: "Do\r\nit\r\n"),
    'spaces around it' => fn () => inV2(body: "\n  Do it  \n\n"),
    'the tag as the last line of the body' => fn () => inV2(body: "Do it\n\nABMS V3"),
]);

it('refuses what else would be read back differently', function () {
    expect(checkV2(inV2(refs: [Ref::link('not a link')])))->toContain('would be read back differently: refs')
        ->and(checkV2(inV2(tldr: "One\rtwo")))->toContain('would be read back differently');
});

it('writes a version 1 message again in version 2', function () {
    $pr = V1Messages::pr()->inVersion(Version::V2);

    expect($pr->version)->toBe(Version::V2)
        ->and($pr->reviewers)->toBe(1)
        ->and($pr->body)->toBe(V1Messages::pr()->body)
        ->and(checkV2($pr))->toBe('')
        ->and(V1Messages::task()->inVersion(Version::V2)->reviewers)->toBeNull()
        ->and($pr->inVersion(Version::V1))->toEqual(V1Messages::pr());
});

it('knows per type whether a body and an addressee are required', function (MessageType $type, string $id, ?bool $body, bool $addressee = false) {
    $message = fn (string $text, ?string $to) => inV2(
        $type,
        project: $type === MessageType::CheckInRequest || $type === MessageType::CheckIn ? null : 'webshop-api',
        body: $text,
        to: $to,
        refs: $type === MessageType::Pr ? [Ref::link('https://example.com/pull/1')] : [],
        id: $id,
        reviewers: $type === MessageType::Pr ? 1 : null,
    );

    expect(str_contains(checkV2($message('', 'codex@pieter')), 'needs a body'))->toBe($body === true)
        ->and(str_contains(checkV2($message('Text.', 'codex@pieter')), 'has no body'))->toBe($body === null)
        ->and(str_contains(checkV2($message($body === null ? '' : 'Text.', null)), 'is always addressed to one AI'))->toBe($addressee);
})->with([
    // true: required, false: optional, null: none
    [MessageType::Task, 'TK-A1B2C3', true],
    [MessageType::Ask, 'AS-D4E5F6', true],
    [MessageType::Fyi, 'FY-G7H8J9', false],
    [MessageType::Pr, 'PR-K1L2M3', true],
    [MessageType::Claim, 'TK-A1B2C3', false],
    [MessageType::Update, 'TK-A1B2C3', false],
    [MessageType::Done, 'TK-A1B2C3', true],
    [MessageType::Released, 'TK-A1B2C3', true],
    [MessageType::Answer, 'AS-D4E5F6', true],
    [MessageType::Approved, 'PR-K1L2M3', false],
    [MessageType::RequestChanges, 'PR-K1L2M3', true, true],
    [MessageType::Merged, 'PR-K1L2M3', false],
    [MessageType::Closed, 'TK-A1B2C3', false],
    [MessageType::CheckInRequest, 'CK-H4J5K6', null, true],
    [MessageType::CheckIn, 'CK-H4J5K6', null],
]);

it('takes a TLDR of 3 characters and 10 refs, not 11', function () {
    $refs = fn (int $count) => array_map(fn (int $n) => Ref::link("https://example.com/{$n}"), range(1, $count));

    expect(checkV2(inV2(tldr: 'abc')))->toBe('')
        ->and(checkV2(inV2(refs: $refs(10))))->toBe('')
        ->and(checkV2(inV2(refs: $refs(11))))->toContain('At most 10 refs');
});

it('refuses a signature or an id on a JOINED, also when the other is missing', function () {
    $joined = fn (?string $signer, ?string $id) => new Message(MessageType::Joined, agent: AgentId::parse('codex@pieter'), signer: $signer !== null ? AgentId::parse($signer) : null, id: $id !== null ? new MessageId($id) : null, version: Version::V2);

    expect(checkV2($joined(null, null)))->toBe('')
        ->and(checkV2($joined('codex@pieter', null)))->toContain('A JOINED has no signature')
        ->and(checkV2($joined(null, 'TK-A1B2C3')))->toContain('A JOINED has no signature');
});

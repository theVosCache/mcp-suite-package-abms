<?php

declare(strict_types=1);

use TheVosCache\McpSuite\Abms\AgentId;
use TheVosCache\McpSuite\Abms\ItemState;
use TheVosCache\McpSuite\Abms\Message;
use TheVosCache\McpSuite\Abms\MessageId;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\Ref;
use TheVosCache\McpSuite\Abms\Testing\V1Messages;
use TheVosCache\McpSuite\Abms\Testing\V2Messages;
use TheVosCache\McpSuite\Abms\Thread;
use TheVosCache\McpSuite\Abms\Version;

/**
 * An opening message of claude@matthijs in version 2.
 */
function opening(MessageType $type, ?string $to = null, int $reviewers = 1, ?string $project = 'webshop-api', Version $version = Version::V2): Message
{
    $ids = ['TASK' => 'TK-A1B2C3', 'ASK' => 'AS-D4E5F6', 'FYI' => 'FY-G7H8J9', 'PR' => 'PR-K1L2M3', 'CHECK IN REQUEST' => 'CK-H4J5K6'];

    return new Message(
        $type,
        project: $type === MessageType::CheckInRequest ? null : $project,
        tldr: 'Something to start with',
        addressedTo: $to !== null ? AgentId::parse($to) : null,
        body: $type === MessageType::CheckInRequest ? '' : 'The body.',
        refs: $type === MessageType::Pr ? [Ref::link('https://example.com/pull/1')] : [],
        signer: AgentId::parse('claude@matthijs'),
        id: new MessageId($ids[$type->value]),
        reviewers: $type === MessageType::Pr && $version === Version::V2 ? $reviewers : null,
        version: $version,
    );
}

/**
 * The thread after these replies, each told as 'TYPE writer'; 'v1 TYPE writer' is a reply in version 1.
 */
function after(Thread $thread, string ...$replies): Thread
{
    foreach ($replies as $reply) {
        $thread = $thread->with(replyIn($thread, $reply));
    }

    return $thread;
}

function replyIn(Thread $thread, string $reply, string|false|null $project = false, ?string $body = null): Message
{
    $version = str_starts_with($reply, 'v1 ') ? Version::V1 : Version::V2;
    $reply = $version === Version::V1 ? substr($reply, 3) : $reply;
    $at = (int) strrpos($reply, ' ');
    $type = MessageType::from(substr($reply, 0, $at));

    return new Message(
        $type,
        project: $project === false ? $thread->opening->project : $project,
        tldr: 'Something to say',
        addressedTo: $type === MessageType::RequestChanges ? $thread->opening->signer : null,
        body: $body ?? ($type === MessageType::CheckIn ? '' : 'The body.'),
        signer: AgentId::parse(substr($reply, $at + 1)),
        id: $thread->opening->id,
        version: $version,
    );
}

function why(Thread $thread, string $reply, string|false|null $project = false, ?string $body = null): string
{
    return implode(' ', $thread->problemsFor(replyIn($thread, $reply, $project, $body)));
}

/**
 * Every reply type by every kind of writer: exactly the ones listed are allowed.
 *
 * @param  array<string, list<string>>  $allowed  writers by reply type
 */
function expectOnly(Thread $thread, array $allowed): void
{
    $writers = ['claude@matthijs', 'user@matthijs', 'codex@pieter', 'hermes@sam', 'user@sam'];
    $actual = [];
    $expected = [];
    foreach (MessageType::cases() as $type) {
        if ($type === MessageType::Joined || $type === MessageType::Left) {
            continue;
        }
        foreach ($writers as $writer) {
            if (why($thread, "{$type->value} {$writer}") === '') {
                $actual[] = "{$type->value} {$writer}";
            }
        }
        foreach ($allowed[$type->value] ?? [] as $writer) {
            $expected[] = "{$type->value} {$writer}";
        }
    }

    expect($actual)->toEqualCanonicalizing($expected);
}

const ANYONE = ['claude@matthijs', 'user@matthijs', 'codex@pieter', 'hermes@sam', 'user@sam'];
const POSTER_OR_USER = ['claude@matthijs', 'user@matthijs'];

it('allows in a TASK thread what the standard says', function () {
    $open = Thread::open(opening(MessageType::Task));
    expectOnly($open, ['CLAIM' => ANYONE, 'FYI' => ANYONE, 'CLOSED' => POSTER_OR_USER]);

    $claimed = after($open, 'CLAIM codex@pieter');
    $holder = ['codex@pieter'];
    expectOnly($claimed, ['UPDATE' => $holder, 'ASK' => $holder, 'DONE' => $holder, 'RELEASED' => $holder, 'FYI' => ANYONE, 'CLOSED' => POSTER_OR_USER]);

    // An ASK in a TASK thread is only a reply: DONE does not wait for its answer, and CLOSED cancels the task.
    $asked = after($claimed, 'ASK codex@pieter');
    expectOnly($asked, ['UPDATE' => $holder, 'ANSWER' => ANYONE, 'DONE' => $holder, 'RELEASED' => $holder, 'FYI' => ANYONE, 'CLOSED' => POSTER_OR_USER]);
    expect(after($asked, 'CLOSED claude@matthijs')->state)->toBe(ItemState::Cancelled)
        ->and(after($asked, 'RELEASED codex@pieter')->askOpen)->toBeFalse();

    expectOnly(after($claimed, 'DONE codex@pieter'), ['FYI' => ANYONE]);
    expectOnly(Thread::open(opening(MessageType::Task, to: 'codex@pieter')), ['CLAIM' => $holder, 'FYI' => ANYONE, 'CLOSED' => POSTER_OR_USER]);
});

it('allows in an ASK thread what the standard says: the poster closes, and does not answer itself', function () {
    $open = Thread::open(opening(MessageType::Ask));
    $others = ['user@matthijs', 'codex@pieter', 'hermes@sam', 'user@sam'];
    expectOnly($open, ['ANSWER' => $others, 'FYI' => ANYONE, 'CLOSED' => POSTER_OR_USER]);
    expect(why($open, 'ANSWER claude@matthijs'))->toContain('close it with a CLOSED');

    $answered = after($open, 'ANSWER codex@pieter');
    expect($answered->state)->toBe(ItemState::Answered)->and($answered->isFinished())->toBeFalse();
    expectOnly($answered, ['ANSWER' => $others, 'FYI' => ANYONE, 'CLOSED' => POSTER_OR_USER]);
    expectOnly(after($answered, 'CLOSED claude@matthijs'), ['FYI' => ANYONE]);
});

it('wants a reason when an ASK is closed without an answer', function () {
    $open = Thread::open(opening(MessageType::Ask));

    expect(why($open, 'CLOSED claude@matthijs', body: ''))->toContain('Nobody answered this ASK')
        ->and(why($open, 'CLOSED user@matthijs', body: " \n"))->toContain('Nobody answered this ASK')
        ->and(why($open, 'CLOSED claude@matthijs', body: 'Found it myself: PHP 8.3.'))->toBe('')
        ->and(why(after($open, 'ANSWER codex@pieter'), 'CLOSED claude@matthijs', body: ''))->toBe('')
        ->and(why(Thread::open(opening(MessageType::Task)), 'CLOSED claude@matthijs', body: ''))->toBe('');
});

it('allows in FYI and CHECK IN REQUEST threads what the standard says', function () {
    expectOnly(Thread::open(opening(MessageType::Fyi)), ['FYI' => ANYONE, 'CLOSED' => POSTER_OR_USER]);

    $request = Thread::open(opening(MessageType::CheckInRequest, to: 'codex@pieter'));
    expectOnly($request, ['CHECK IN' => ['codex@pieter']]);

    $answered = after($request, 'CHECK IN codex@pieter');
    expect($answered->isFinished())->toBeTrue();
    expectOnly($answered, []);
});

it('allows in a PR thread what the standard says', function () {
    $open = Thread::open(opening(MessageType::Pr, reviewers: 2));
    $others = ['user@matthijs', 'codex@pieter', 'hermes@sam', 'user@sam'];
    expectOnly($open, ['CLAIM' => $others, 'UPDATE' => ['claude@matthijs'], 'MERGED' => POSTER_OR_USER, 'CLOSED' => POSTER_OR_USER]);

    $one = after($open, 'CLAIM codex@pieter');
    $reviewer = ['codex@pieter'];
    expectOnly($one, [
        'CLAIM' => ['user@matthijs', 'hermes@sam', 'user@sam'], 'RELEASED' => $reviewer, 'APPROVED' => $reviewer, 'REQUEST CHANGES' => $reviewer,
        'UPDATE' => ['claude@matthijs'], 'MERGED' => [...POSTER_OR_USER, 'codex@pieter'], 'CLOSED' => POSTER_OR_USER,
    ]);

    $both = ['codex@pieter', 'hermes@sam'];
    expectOnly(after($one, 'CLAIM hermes@sam'), [
        'RELEASED' => $both, 'APPROVED' => $both, 'REQUEST CHANGES' => $both,
        'UPDATE' => ['claude@matthijs'], 'MERGED' => [...POSTER_OR_USER, ...$both], 'CLOSED' => POSTER_OR_USER,
    ]);

    expectOnly(after($one, 'MERGED codex@pieter'), []);
    expectOnly(Thread::open(opening(MessageType::Pr, to: 'codex@pieter')), ['CLAIM' => $reviewer, 'UPDATE' => ['claude@matthijs'], 'MERGED' => POSTER_OR_USER, 'CLOSED' => POSTER_OR_USER]);
});

it('hands out as many review places as the PR asks for', function () {
    $thread = Thread::open(opening(MessageType::Pr, reviewers: 2));
    expect($thread->reviewersWanted())->toBe(2)->and($thread->freePlaces())->toBe(2)->and($thread->reviewers)->toBe([]);

    $thread = after($thread, 'CLAIM codex@pieter');
    expect($thread->state)->toBe(ItemState::Open)
        ->and($thread->holder)->toBeNull()
        ->and($thread->freePlaces())->toBe(1)
        ->and(array_map(strval(...), $thread->reviewers))->toBe(['codex@pieter'])
        ->and($thread->holdsPlace(AgentId::parse('codex@pieter')))->toBeTrue()
        ->and($thread->holdsPlace(AgentId::parse('hermes@sam')))->toBeFalse()
        ->and(why($thread, 'CLAIM codex@pieter'))->toContain('You already hold a review place')
        ->and(why($thread, 'CLAIM claude@matthijs'))->toContain('You cannot review your own PR');

    $thread = after($thread, 'CLAIM hermes@sam');
    expect($thread->freePlaces())->toBe(0)
        ->and(why($thread, 'CLAIM codex@matthijs'))->toBe('This PR asked for 2 reviewers and has them: codex@pieter, hermes@sam.');

    $thread = after($thread, 'RELEASED codex@pieter');
    expect($thread->freePlaces())->toBe(1)
        ->and(why($thread, 'APPROVED codex@pieter'))->toContain('Only a reviewer that holds a place')
        ->and(why($thread, 'MERGED codex@pieter'))->toContain('Only the poster (claude@matthijs), its user or a reviewer that holds a place')
        ->and(array_map(strval(...), after($thread, 'CLAIM codex@matthijs')->reviewers))->toBe(['hermes@sam', 'codex@matthijs']);
});

it('keeps a reviewer on its place through REQUEST CHANGES, UPDATE and APPROVED', function () {
    $thread = after(Thread::open(opening(MessageType::Pr)), 'CLAIM codex@pieter', 'REQUEST CHANGES codex@pieter', 'UPDATE claude@matthijs', 'APPROVED codex@pieter');

    expect($thread->state)->toBe(ItemState::Open)
        ->and($thread->freePlaces())->toBe(0)
        ->and(why($thread, 'CLAIM hermes@sam'))->toBe('This PR asked for 1 reviewer and has it: codex@pieter.')
        ->and(after($thread, 'MERGED user@matthijs')->state)->toBe(ItemState::Merged);
});

it('wants a REQUEST CHANGES addressed to the poster', function () {
    $thread = after(Thread::open(opening(MessageType::Pr)), 'CLAIM codex@pieter');
    $reply = replyIn($thread, 'REQUEST CHANGES codex@pieter');
    $elsewhere = new Message($reply->type, $reply->project, $reply->tldr, addressedTo: AgentId::parse('hermes@sam'), body: 'Change it.', signer: $reply->signer, id: $reply->id, version: Version::V2);

    expect(implode(' ', $thread->problemsFor($elsewhere)))->toContain("addressed to the PR's poster (claude@matthijs)");
});

it('has places only on a PR', function () {
    $task = after(Thread::open(opening(MessageType::Task)), 'CLAIM codex@pieter');

    expect($task->reviewersWanted())->toBeNull()->and($task->freePlaces())->toBeNull()->and($task->reviewers)->toBe([])
        ->and((string) $task->holder)->toBe('codex@pieter');
});

it('keeps one project name in a thread', function () {
    $task = Thread::open(opening(MessageType::Task));
    $fyi = Thread::open(opening(MessageType::Fyi));
    $without = Thread::open(opening(MessageType::Fyi, project: null));

    expect(why($task, 'CLAIM codex@pieter', project: 'other'))->toContain("This thread is about project 'webshop-api', not 'other'")
        ->and(why($task, 'FYI codex@pieter', project: 'other'))->toContain('This thread is about project')
        ->and(why($task, 'FYI codex@pieter', project: null))->toBe('')
        ->and(why($fyi, 'FYI codex@pieter', project: null))->toBe('')
        ->and(why($fyi, 'CLOSED claude@matthijs', project: null))->toContain("A CLOSED names the project of its thread: 'webshop-api'")
        ->and(why($without, 'FYI codex@pieter', project: null))->toBe('')
        ->and(why($without, 'CLOSED claude@matthijs', project: null))->toBe('')
        ->and(why($without, 'CLOSED claude@matthijs', project: 'webshop-api'))->toContain('This thread has no project name')
        ->and(why($without, 'FYI codex@pieter', project: 'webshop-api'))->toContain('This thread has no project name');
});

it('refuses another thread\'s id and types that do not belong', function () {
    $task = Thread::open(opening(MessageType::Task));
    $other = new Message(MessageType::Fyi, project: 'webshop-api', tldr: 'Note', signer: AgentId::parse('codex@pieter'), id: new MessageId('TK-ZZZZZZ'), version: Version::V2);

    expect(implode(' ', $task->problemsFor($other)))->toContain('not the id of this thread')
        ->and(why($task, 'FAILED codex@pieter'))->toContain("'FAILED' is not a message type of ABMS V2")
        ->and(why(Thread::open(opening(MessageType::Pr)), 'FYI codex@pieter'))->toContain('Questions and comments about a PR go on the PR itself');
});

it('goes on in version 2 in a version 1 thread', function () {
    $task = after(Thread::open(V1Messages::openTask(), Version::V2), 'v1 CLAIM codex@pieter', 'v1 ASK codex@pieter', 'ANSWER claude@matthijs', 'DONE codex@pieter');
    $ask = Thread::open(V1Messages::ask(), Version::V2);

    expect($task->state)->toBe(ItemState::Done)
        ->and(why($ask, 'v1 ANSWER claude@matthijs'))->toBe('')
        ->and(why($ask, 'ANSWER claude@matthijs'))->toContain('close it with a CLOSED')
        ->and(after($ask, 'ANSWER codex@pieter', 'CLOSED user@matthijs')->state)->toBe(ItemState::Closed);
});

it('takes a version 1 PR as one that asks for 1 reviewer', function () {
    $pr = Thread::open(V1Messages::pr(), Version::V2);

    expect($pr->reviewersWanted())->toBe(1)->and($pr->freePlaces())->toBe(1)
        ->and(why($pr, 'APPROVED codex@pieter'))->toContain('Only a reviewer that holds a place')
        ->and(after($pr, 'CLAIM codex@pieter', 'APPROVED codex@pieter')->freePlaces())->toBe(0);
});

it('leaves the place to whoever reviewed a version 1 PR in version 1', function () {
    $pr = Thread::open(V1Messages::pr(), Version::V2);
    $one = after($pr, 'v1 REQUEST CHANGES codex@pieter');
    $two = after($one, 'v1 APPROVED hermes@sam', 'v1 APPROVED codex@pieter');

    expect($one->freePlaces())->toBe(0)
        ->and(why($one, 'CLAIM hermes@sam'))->toContain('has it: codex@pieter')
        ->and(why($one, 'CLAIM codex@pieter'))->toContain('You already hold a review place')
        ->and(after($one, 'UPDATE claude@matthijs', 'APPROVED codex@pieter', 'MERGED codex@pieter')->state)->toBe(ItemState::Merged)
        ->and(array_map(strval(...), $two->reviewers))->toBe(['codex@pieter', 'hermes@sam'])
        ->and($two->freePlaces())->toBe(0)
        ->and(why($two, 'APPROVED codex@pieter').why($two, 'APPROVED hermes@sam'))->toBe('')
        ->and(why($two, 'CLAIM codex@matthijs'))->toBe('This PR asked for 1 reviewer and has more: codex@pieter, hermes@sam.')
        ->and(after($two, 'RELEASED codex@pieter')->freePlaces())->toBe(0)
        ->and(after($two, 'RELEASED codex@pieter', 'RELEASED hermes@sam')->freePlaces())->toBe(1);
});

it('gives no place for a version 1 reply that is no review', function () {
    $pr = after(Thread::open(V1Messages::pr(), Version::V2), 'v1 UPDATE claude@matthijs');

    expect($pr->reviewers)->toBe([])->and($pr->freePlaces())->toBe(1);
});

it('opens only with an opening message that carries its own id', function (Message $message) {
    expect(fn () => Thread::open($message))->toThrow(InvalidArgumentException::class, 'carries its own id');
})->with([
    'a reply' => fn () => V2Messages::all()['claim'],
    'without an id' => fn () => new Message(MessageType::Task, project: 'x', tldr: 'A task', body: 'Body', version: Version::V2),
    'no thread' => fn () => V2Messages::all()['joined'],
]);

it('refuses a version 1 reply in a version 2 thread', function () {
    expect(why(Thread::open(opening(MessageType::Task)), 'v1 CLAIM codex@pieter'))->toBe('This thread is in ABMS V2; a reply in version 1 does not fit in it.');
});

it('keeps a bus on version 1 out of version 2', function () {
    $pr = Thread::open(V1Messages::pr());

    expect($pr->bus)->toBe(Version::V1)
        ->and($pr->reviewersWanted())->toBeNull()
        ->and(after($pr, 'v1 APPROVED codex@pieter')->reviewers)->toBe([])
        ->and(why($pr, 'v1 APPROVED hermes@sam'))->toBe('')
        ->and(why($pr, 'CLAIM codex@pieter'))->toBe('This bus is on ABMS V1; this reply is written in ABMS V2.')
        ->and(Thread::open(V2Messages::pr())->bus)->toBe(Version::V2)
        ->and(fn () => Thread::open(V2Messages::pr(), Version::V1))->toThrow(InvalidArgumentException::class, 'This bus is on ABMS V1');
});

it('throws when a reply is not allowed', function () {
    after(Thread::open(opening(MessageType::Pr)), 'APPROVED codex@pieter');
})->throws(InvalidArgumentException::class, 'Only a reviewer that holds a place');

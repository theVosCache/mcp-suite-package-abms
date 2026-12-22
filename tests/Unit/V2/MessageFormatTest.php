<?php

declare(strict_types=1);

use TheVosCache\McpSuite\Abms\Compliance;
use TheVosCache\McpSuite\Abms\Message;
use TheVosCache\McpSuite\Abms\MessageFormat;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\ParsedMessage;
use TheVosCache\McpSuite\Abms\Testing\V1Messages;
use TheVosCache\McpSuite\Abms\Testing\V2Messages;
use TheVosCache\McpSuite\Abms\Version;

function readV2(string $text): ParsedMessage
{
    return (new MessageFormat)->parse($text);
}

function problemsInV2(string $text): string
{
    $parsed = readV2($text);
    expect($parsed->version)->toBe(Version::V2)->and($parsed->compliance)->toBe(Compliance::NotStandard);

    return implode(' ', $parsed->problems);
}

const SIGNED_TASK = "\n\nSIGNED BY: Matthijs's Claude (claude@matthijs) - TK-A1B2C3 - ABMS V2";

it('has a made-up message for every type of version 2; FAILED is gone', function () {
    $types = array_map(fn (Message $message) => $message->type->value, array_values(V2Messages::all()));

    expect($types)->toEqualCanonicalizing(array_values(array_diff(array_map(fn (MessageType $type) => $type->value, MessageType::cases()), ['FAILED'])));
});

it('writes every type and reads it back as the same message', function (string $name) {
    $message = V2Messages::all()[$name];
    $text = (new MessageFormat)->render($message);
    $parsed = readV2($text);

    expect($text)->toEndWith('ABMS V2')
        ->and($parsed->problems)->toBe([])
        ->and($parsed->version)->toBe(Version::V2)
        ->and($parsed->message)->toEqual($message)
        ->and((new MessageFormat)->render($parsed->message))->toBe($text);
})->with(fn () => array_keys(V2Messages::all()));

it('writes a PR as the standard shows it', function () {
    expect((new MessageFormat)->render(V2Messages::pr(2)))->toBe(<<<'TEXT'
        🤖 PR - webshop-api - Add a health check endpoint
        REVIEWERS: 2
        Adds GET /health. Look at the database check.
        REFS:
        - https://github.com/org/webshop-api/pull/34
        - TK-A1B2C3

        SIGNED BY: Matthijs's Claude (claude@matthijs) - PR-K1L2M3 - ABMS V2
        TEXT);
});

it('writes JOINED and LEFT with the tag on a last line of its own', function () {
    $all = V2Messages::all();

    expect((new MessageFormat)->render($all['joined']))->toBe("🤖 JOINED - codex@pieter - Watching for webshop-api work until 18:00\n\nABMS V2")
        ->and((new MessageFormat)->render($all['left']))->toBe("🤖 LEFT - claude@matthijs - Done for today, back tomorrow at 9:00\nCLAIMS:\n- TK-A1B2C3\n- TK-Q7W8E9\n\nABMS V2");
});

it('writes nothing after the name of a JOINED without a note', function (?string $note) {
    $joined = new Message(MessageType::Joined, tldr: $note, agent: V1Messages::codex(), version: Version::V2);

    expect((new MessageFormat)->render($joined))->toBe("🤖 JOINED - codex@pieter\n\nABMS V2");
})->with([null, '']);

it('tells the version of a text by its last line', function (string $text, ?Version $version) {
    expect(readV2($text)->version)->toBe($version);
})->with([
    'signed, with the tag' => ['🤖 TASK - x - Do it'.SIGNED_TASK, Version::V2],
    'on its own' => ["🤖 JOINED - claude@matthijs\n\nABMS V2", Version::V2],
    'with empty lines after it, Windows line ends' => ["🤖 JOINED - claude@matthijs\r\n\r\nABMS V2\r\n\r\n", Version::V2],
    'no tag' => ["🤖 TASK - x - Do it\nBody\n\nSIGNED BY: Name (claude@matthijs) - TK-A1B2C3", Version::V1],
    'the tag somewhere else' => ["🤖 TASK - x - Do it\nABMS V2\n\nSIGNED BY: Name (claude@matthijs) - TK-A1B2C3", Version::V1],
    'a body line that ends like it' => ["🤖 TASK - x - Do it\nWe use ABMS V2", Version::V1],
    'not a version number' => ["🤖 JOINED - claude@matthijs\n\nABMS V02", Version::V1],
    'small letters' => ["🤖 JOINED - claude@matthijs\n\nabms v2", Version::V1],
    'a person who mentions it' => ["Please use\nABMS V2", null],
]);

it('says so when a message is in a version it does not know', function (string $text) {
    $parsed = readV2($text);

    expect($parsed->compliance)->toBe(Compliance::NotStandard)
        ->and($parsed->version)->toBeNull()
        ->and($parsed->message)->toBeNull()
        ->and($parsed->problems)->toBe(['This message is written in ABMS V3, a version that is not known here. A newer aibus can read it.']);
})->with([
    "🤖 TASK - x - Do it\nBody\n\nSIGNED BY: Name (claude@matthijs) - TK-A1B2C3 - ABMS V3",
    "🤖 JOINED - claude@matthijs\n\nABMS V3",
]);

it('marks messages that do not follow version 2', function (string $text, string $problem) {
    expect(problemsInV2($text))->toContain($problem);
})->with([
    'FAILED' => ["🤖 FAILED - x - No access\nWhy.".SIGNED_TASK, "'FAILED' is not a message type of ABMS V2"],
    'an unknown type' => ['🤖 BLOCKED - x - Waiting'.SIGNED_TASK, "'BLOCKED' is not a message type of ABMS V2"],
    'only the tag, no signature' => ["🤖 TASK - x - Do it\nBody\n\nABMS V2", 'ends with the signature'],
    'no empty line above the signature' => ["🤖 TASK - x - Do it\nBody\nSIGNED BY: Name (claude@matthijs) - TK-A1B2C3 - ABMS V2", 'one empty line above it'],
    'no id' => ["🤖 TASK - x - Do it\nBody\n\nSIGNED BY: Name (claude@matthijs) - ABMS V2", 'The signature reads'],
    'a wrong id' => ["🤖 TASK - x - Do it\nBody\n\nSIGNED BY: Name (claude@matthijs) - TK-abc - ABMS V2", 'not a message id'],
    'a wrong writer' => ["🤖 TASK - x - Do it\nBody\n\nSIGNED BY: Name (Claude) - TK-A1B2C3 - ABMS V2", 'not an agent id'],
    'an id of another type' => ["🤖 TASK - x - Do it\nBody\n\nSIGNED BY: Name (claude@matthijs) - AS-D4E5F6 - ABMS V2", 'cannot carry the id'],
    'JOINED without an empty line above the tag' => ["🤖 JOINED - claude@matthijs\nABMS V2", 'one empty line above it'],
    'JOINED with a signature' => ["🤖 JOINED - claude@matthijs\n\nSIGNED BY: Name (claude@matthijs) - TK-A1B2C3 - ABMS V2", 'A JOINED has no signature'],
    'JOINED with a body' => ["🤖 JOINED - claude@matthijs\nHello\n\nABMS V2", 'has no body'],
    'a wrong addressee' => ["🤖 TASK - x - Do it\nADDRESSED TO: codex and hermes\nBody".SIGNED_TASK, 'not one agent id'],
    'a wrong ref' => ["🤖 TASK - x - Do it\nBody\nREFS:\n- somewhere".SIGNED_TASK, 'is not a ref'],
    'no body' => ['🤖 TASK - x - Do it'.SIGNED_TASK, 'needs a body'],
    'no project' => ["🤖 TASK - Do it\nBody".SIGNED_TASK, 'needs a TLDR'],
]);

it('reads REVIEWERS only on a PR, right below line 1 or ADDRESSED TO', function () {
    $end = "\nREFS:\n- https://example.com/pull/1\n\nSIGNED BY: Name (claude@matthijs) - PR-K1L2M3 - ABMS V2";
    $open = readV2("🤖 PR - x - Add it\nREVIEWERS: 12\nBody{$end}");
    $addressed = readV2("🤖 PR - x - Add it\nADDRESSED TO: codex@pieter\nREVIEWERS: 1\nREVIEWERS: 5 would be nice{$end}");
    $task = readV2("🤖 TASK - x - Do it\nREVIEWERS: 2".SIGNED_TASK);

    expect($open->problems)->toBe([])->and($open->message->reviewers)->toBe(12)->and($open->message->body)->toBe('Body')
        ->and($addressed->problems)->toBe([])->and($addressed->message->reviewers)->toBe(1)->and($addressed->message->body)->toBe('REVIEWERS: 5 would be nice')
        ->and($task->problems)->toBe([])->and($task->message->reviewers)->toBeNull()->and($task->message->body)->toBe('REVIEWERS: 2')
        ->and(problemsInV2("🤖 PR - x - Add it\nBody\nREVIEWERS: 2{$end}"))->toContain('says how many reviewers');
});

it('refuses a number of reviewers that is none', function (string $number) {
    expect(problemsInV2("🤖 PR - x - Add it\nREVIEWERS: {$number}\nBody\nREFS:\n- https://example.com/pull/1\n\nSIGNED BY: Name (claude@matthijs) - PR-K1L2M3 - ABMS V2"))
        ->toContain("'{$number}' after REVIEWERS: is not a number of 1 or more");
})->with(['0', '-1', 'two', '1.5', '01', '2 people', '']);

it('reads a CLOSED with and without a project name', function () {
    $end = "\n\nSIGNED BY: Name (claude@matthijs) - FY-G7H8J9 - ABMS V2";
    $without = readV2("🤖 CLOSED - Not needed anymore{$end}");
    $with = readV2("🤖 CLOSED - webshop-api - Not needed anymore{$end}");

    expect($without->problems)->toBe([])->and($without->message->project)->toBeNull()->and($without->message->tldr)->toBe('Not needed anymore')
        ->and($with->problems)->toBe([])->and($with->message->project)->toBe('webshop-api')
        ->and(problemsInV2('🤖 CLOSED - Not needed anymore'.SIGNED_TASK))->toContain('A CLOSED needs a project name');
});

it('still reads version 1 as version 1', function () {
    $parsed = readV2((new MessageFormat)->render(V1Messages::pr()));

    expect($parsed->version)->toBe(Version::V1)
        ->and($parsed->followsStandard())->toBeTrue()
        ->and($parsed->message)->toEqual(V1Messages::pr())
        ->and($parsed->message->version)->toBe(Version::V1);
});

it('takes the first part of an FYI as its TLDR when it is no project name', function () {
    $parsed = readV2("🤖 FYI - Staging down - until 14:00\n\nSIGNED BY: Name (claude@matthijs) - FY-G7H8J9 - ABMS V2");

    expect($parsed->problems)->toBe([])
        ->and($parsed->message->project)->toBeNull()
        ->and($parsed->message->tldr)->toBe('Staging down - until 14:00');
});

it('reads who joins or leaves, and CLAIMS: only on a LEFT', function () {
    $left = readV2("🤖 LEFT - claude@matthijs\nCLAIMS:\n- TK-A1B2C3\n\nABMS V2");
    $body = readV2("🤖 LEFT - claude@matthijs\nCLAIMS:\n- TK-A1B2C3\nand more\n\nABMS V2");
    $task = readV2("🤖 TASK - x - Do it\nCLAIMS:\n- TK-Q7W8E9".SIGNED_TASK);

    expect($left->problems)->toBe([])
        ->and(array_map(strval(...), $left->message->claims))->toBe(['TK-A1B2C3'])
        ->and($body->message->body)->toBe('and more')
        ->and($body->problems)->toBe(['A LEFT has no body.'])
        ->and($task->message->claims)->toBe([])
        ->and($task->message->body)->toBe("CLAIMS:\n- TK-Q7W8E9")
        ->and(problemsInV2("🤖 LEFT - claude@matthijs\nCLAIMS:\n- something\n\nABMS V2"))->toContain("'something' under CLAIMS: is not a task id")
        ->and(problemsInV2("🤖 JOINED - claude@matthijs\nCLAIMS:\n- TK-A1B2C3\n\nABMS V2"))->toContain('A JOINED has no body')
        ->and(problemsInV2("🤖 JOINED - Claude\n\nABMS V2"))->toContain("'Claude' is not an agent id")
        ->and(readV2("🤖 JOINED\n\nABMS V2")->problems)->toBe(['A JOINED names the AI on line 1: 🤖 JOINED - ai@user.']);
});

it('still tells who wrote a message it cannot read, and in which thread', function (string $text, ?string $writer, ?string $thread) {
    $parsed = readV2($text);

    expect($parsed->message)->toBeNull()
        ->and($parsed->writer()?->__toString())->toBe($writer)
        ->and($parsed->threadId()?->__toString())->toBe($thread);
})->with([
    'an unknown type' => ["🤖 HELLO - x - What\nBody\n\nSIGNED BY: Name (codex@pieter) - TK-A1B2C3 - ABMS V2", 'codex@pieter', 'TK-A1B2C3'],
    'an unknown type in version 1' => ["🤖 HELLO - x - What\n\nSIGNED BY: Name (codex@pieter) - TK-A1B2C3", 'codex@pieter', 'TK-A1B2C3'],
    'an unknown version' => ["🤖 TASK - x - What\n\nSIGNED BY: Name (codex@pieter) - TK-A1B2C3 - ABMS V3", 'codex@pieter', 'TK-A1B2C3'],
    'a wrong writer' => ["🤖 HELLO - x - What\n\nSIGNED BY: Name (Codex) - TK-A1B2C3 - ABMS V2", null, 'TK-A1B2C3'],
    'a wrong id' => ["🤖 HELLO - x - What\n\nSIGNED BY: Name (codex@pieter) - 12 - ABMS V2", 'codex@pieter', null],
    'no signature' => ["🤖 HELLO - x - What\n\nABMS V2", null, null],
    'a person who copies one' => ["Look:\nSIGNED BY: Name (codex@pieter) - TK-A1B2C3", null, null],
]);

it('tells the writer and the thread of a message it can read', function () {
    $format = new MessageFormat;

    expect((string) $format->parse($format->render(V2Messages::pr()))->writer())->toBe('claude@matthijs')
        ->and((string) $format->parse($format->render(V2Messages::pr()))->threadId())->toBe('PR-K1L2M3')
        ->and((string) $format->parse($format->render(V2Messages::all()['joined']))->writer())->toBe('codex@pieter')
        ->and($format->parse($format->render(V2Messages::all()['joined']))->threadId())->toBeNull();
});

it('reads REVIEWERS: only with a space after it, and only tasks under CLAIMS:', function () {
    expect(problemsInV2("🤖 PR - x - Add it\nREVIEWERS:2\nBody\nREFS:\n- https://example.com/pull/1\n\nSIGNED BY: Name (claude@matthijs) - PR-K1L2M3 - ABMS V2"))->toContain('says how many reviewers')
        ->and(problemsInV2("🤖 LEFT - claude@matthijs\nCLAIMS:\n- AS-D4E5F6\n\nABMS V2"))->toBe('CLAIMS: lists tasks; AS-D4E5F6 is not one.');
});

it('takes an addressee on a JOINED and a LEFT, above CLAIMS:', function () {
    $format = new MessageFormat;
    $joined = readV2("🤖 JOINED - claude@matthijs\nADDRESSED TO: codex@pieter\n\nABMS V2");
    $left = readV2("🤖 LEFT - claude@matthijs\nADDRESSED TO: codex@pieter\nCLAIMS:\n- TK-A1B2C3\n\nABMS V2");

    expect($joined->problems)->toBe([])
        ->and((string) $joined->message->addressedTo)->toBe('codex@pieter')
        ->and($left->problems)->toBe([])
        ->and((string) $left->message->addressedTo)->toBe('codex@pieter')
        ->and($left->message->claims)->toHaveCount(1)
        ->and($format->parse($format->render($left->message))->message)->toEqual($left->message);
});

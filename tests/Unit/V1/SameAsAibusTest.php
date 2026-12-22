<?php

declare(strict_types=1);

use TheVosCache\McpSuite\Abms\AgentId;
use TheVosCache\McpSuite\Abms\BusChecks;
use TheVosCache\McpSuite\Abms\BusKind;
use TheVosCache\McpSuite\Abms\Message;
use TheVosCache\McpSuite\Abms\MessageFormat;
use TheVosCache\McpSuite\Abms\MessageId;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\Thread;

/**
 * Version 1 answers exactly as aibus 0.5.0, its faults included. The answers were recorded from aibus itself
 * (tests/Fixtures/make-v1-answers.php).
 *
 * @return array{read: list<array<string, mixed>>, built: list<array<string, mixed>>, threads: list<array<string, mixed>>}
 */
function aibusAnswers(): array
{
    static $answers = null;

    return $answers ??= json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/v1-answers.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Texts that end with a version tag are not version 1 anymore; aibus 0.5.0 could not know that.
 */
function hasTag(string $text): bool
{
    return preg_match('/(^|\n|- )ABMS V[0-9]+$/', rtrim($text)) === 1;
}

it('reads, writes and checks every text as aibus 0.5.0 does', function () {
    $format = new MessageFormat;
    $checks = new BusChecks;
    $compared = 0;

    foreach (aibusAnswers()['read'] as $answer) {
        if (hasTag($answer['text'])) {
            continue;
        }
        $parsed = $format->parse($answer['text']);
        $message = $parsed->message;

        expect([
            'text' => $answer['text'],
            'compliance' => $parsed->compliance->name,
            'problems' => $parsed->problems,
            'written' => $message !== null ? $format->render($message) : null,
            'local' => $message !== null ? $checks->check($message, BusKind::Local) : null,
            'remote' => $message !== null ? $checks->check($message, BusKind::Remote, null, 3) : null,
        ])->toBe($answer);
        $compared++;
    }

    expect($compared)->toBeGreaterThan(400);
});

it('writes and checks messages built in code as aibus 0.5.0 does', function () {
    foreach (aibusAnswers()['built'] as $answer) {
        $spec = $answer['message'];
        $message = new Message(
            MessageType::from($spec['type']),
            project: $spec['project'] ?? null,
            tldr: $spec['tldr'] ?? null,
            agent: isset($spec['agent']) ? AgentId::parse($spec['agent']) : null,
            addressedTo: isset($spec['to']) ? AgentId::parse($spec['to']) : null,
            body: $spec['body'] ?? '',
            claims: array_map(fn (string $id) => new MessageId($id), $spec['claims'] ?? []),
            signer: isset($spec['signer']) ? AgentId::parse($spec['signer']) : null,
            id: isset($spec['id']) ? new MessageId($spec['id']) : null,
        );

        expect(['message' => $spec, 'written' => (new MessageFormat)->render($message), 'problems' => (new BusChecks)->check($message, BusKind::Local)])->toBe($answer);
    }
});

it('walks every thread as aibus 0.5.0 does', function () {
    $format = new MessageFormat;
    $checks = new BusChecks;

    foreach (aibusAnswers()['threads'] as $recorded) {
        $thread = Thread::open($format->parse($recorded['opening'])->message);

        foreach ($recorded['steps'] as $step) {
            $reply = $format->parse($step['text'])->message;
            $problems = $thread->problemsFor($reply);
            if ($problems === []) {
                $thread = $thread->with($reply);
            }

            expect([
                'text' => $step['text'],
                'problems' => $problems,
                'checked' => $checks->check($reply, BusKind::Local, $thread),
                'state' => $thread->state->value,
                'holder' => $thread->holder !== null ? (string) $thread->holder : null,
                'askOpen' => $thread->askOpen,
                'finished' => $thread->isFinished(),
            ])->toBe($step);
        }
    }
});

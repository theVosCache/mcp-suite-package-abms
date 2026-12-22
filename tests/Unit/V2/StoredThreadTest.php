<?php

declare(strict_types=1);

use TheVosCache\McpSuite\Abms\ItemState;
use TheVosCache\McpSuite\Abms\MessageFormat;
use TheVosCache\McpSuite\Abms\StoredThread;
use TheVosCache\McpSuite\Abms\Testing\V1Messages;
use TheVosCache\McpSuite\Abms\Testing\V2Messages;
use TheVosCache\McpSuite\Abms\Thread;
use TheVosCache\McpSuite\Abms\Version;

function text(string $lines, string $writer, string $id = 'TK-A1B2C3', bool $v1 = false): string
{
    return "🤖 {$lines}\n\nSIGNED BY: Name ({$writer}) - {$id}".($v1 ? '' : ' - ABMS V2');
}

it('builds a thread from what a bus holds', function () {
    $stored = Thread::fromTexts([
        text("TASK - x - A task\nBody", 'claude@sam'),
        text('CLAIM - x - Mine', 'codex@pieter'),
        text("DONE - x - Finished\nIt works.", 'codex@pieter'),
    ], Version::V2);

    expect($stored)->toBeInstanceOf(StoredThread::class)
        ->and($stored->thread->state)->toBe(ItemState::Done)
        ->and($stored->thread->replies)->toHaveCount(2)
        ->and($stored->skipped)->toBe([]);
});

it('skips and lists what does not count, and goes on after it', function () {
    $stored = Thread::fromTexts([
        text("TASK - x - A task\nBody", 'claude@sam'),
        text('CLAIM - Wrong Project - Mine', 'hermes@sam'),
        text('MERGED - x - Not for a task', 'hermes@sam'),
        'Nice task!',
        "🤖 HELLO - x - What\n\nABMS V2",
        "🤖 CLAIM - x - Mine\n\nSIGNED BY: Name (hermes@sam) - TK-A1B2C3 - ABMS V3",
        text('CLAIM - x - Mine', 'codex@pieter'),
        text('DONE - x - Finished', 'codex@pieter'),
        text('CLAIM - x - Too late', 'hermes@sam'),
    ], Version::V2);

    expect($stored->thread->state)->toBe(ItemState::Claimed)
        ->and((string) $stored->thread->holder)->toBe('codex@pieter')
        ->and($stored->thread->replies)->toHaveCount(1)
        ->and(array_keys($stored->skipped))->toBe([1, 2, 3, 4, 5, 7, 8])
        ->and(implode(' ', $stored->skipped[1]))->toContain('is not a project name')
        ->and(implode(' ', $stored->skipped[2]))->toContain('TK-A1B2C3')
        ->and(implode(' ', $stored->skipped[3]))->toContain('written by a person')
        ->and(implode(' ', $stored->skipped[4]))->toContain("'HELLO' is not a message type")
        ->and(implode(' ', $stored->skipped[5]))->toContain('ABMS V3')
        ->and(implode(' ', $stored->skipped[7]))->toContain('needs a body')
        ->and(implode(' ', $stored->skipped[8]))->toContain('already claimed by codex@pieter');
});

it('starts at the first message that opens the thread', function () {
    $claim = text('CLAIM - x - Mine', 'codex@pieter');
    $none = Thread::fromTexts([$claim], Version::V2);
    $late = Thread::fromTexts([$claim, text("TASK - x - A task\nBody", 'claude@sam'), $claim], Version::V2);

    expect($none->thread)->toBeNull()
        ->and($none->skipped)->toBe([0 => ['There is no opening message before it.']])
        ->and((string) $late->thread->holder)->toBe('codex@pieter')
        ->and(array_keys($late->skipped))->toBe([0])
        ->and(Thread::fromTexts([], Version::V2)->thread)->toBeNull();
});

it('counts the version 1 texts that version 1 took, so a thread does not change when its bus moves', function () {
    // aibus 0.5.0 took bodies that read back as wrong refs or a wrong addressee.
    $stored = Thread::fromTexts([
        text("TASK - x - A task\nBody\nREFS:\n- not a ref", 'claude@sam', v1: true),
        text("CLAIM - x - Mine\nADDRESSED TO: nobody\nToday", 'codex@pieter', v1: true),
        text("DONE - x - Finished\nIt works.\nREFS:\n- the wiki", 'codex@pieter', v1: true),
    ], Version::V2);

    expect($stored->thread->state)->toBe(ItemState::Done)->and($stored->skipped)->toBe([]);
});

it('skips version 1 replies that version 1 would never have posted', function (string $reply, string $problem) {
    $task = text("TASK - x - A task\nBody", 'claude@sam', v1: true);
    $claim = text('CLAIM - x - Mine', 'codex@pieter', v1: true);
    $stored = Thread::fromTexts([$task, $reply, $claim], Version::V2);

    expect((string) $stored->thread->holder)->toBe('codex@pieter')
        ->and(array_keys($stored->skipped))->toBe([1])
        ->and(implode(' ', $stored->skipped[1]))->toContain($problem);
})->with([
    'no readable writer' => [text('CLAIM - x - Mine', 'Codex', v1: true), 'is not an agent id'],
    'a wrong project name' => [text('CLAIM - Wrong Project - Mine', 'hermes@sam', v1: true), 'is not a project name'],
    'no signature' => ["🤖 CLAIM - x - Mine\nBody", 'ends with the signature'],
]);

it('skips a version 1 DONE without its body and a broken version 1 review', function () {
    $task = Thread::fromTexts([
        text("TASK - x - A task\nBody", 'claude@sam', v1: true), text('CLAIM - x - Mine', 'codex@pieter', v1: true), text('DONE - x - Finished', 'codex@pieter', v1: true),
    ], Version::V2);
    $pr = Thread::fromTexts([
        text("PR - x - Add it\nBody\nREFS:\n- https://example.com/pull/1", 'claude@sam', 'PR-K1L2M3', v1: true), text('APPROVED - Wrong Project - Good', 'codex@pieter', 'PR-K1L2M3', v1: true),
    ], Version::V2);

    expect($task->thread->state)->toBe(ItemState::Claimed)->and(array_keys($task->skipped))->toBe([2])
        ->and($pr->thread->freePlaces())->toBe(1)->and(array_keys($pr->skipped))->toBe([1]);
});

it('keeps a version 1 opening message, whatever is wrong with it', function () {
    $stored = Thread::fromTexts([text("TASK - x - A task\nREFS:\n- not a ref", 'claude@sam', v1: true), text('CLAIM - x - Mine', 'codex@pieter')], Version::V2);

    expect($stored->thread->state)->toBe(ItemState::Claimed);
});

it('builds a thread as version 1 does on a version 1 bus', function () {
    $task = text("TASK - x - A task\nBody", 'claude@sam', v1: true);

    expect(Thread::fromTexts([$task, text('CLAIM - Wrong Project - Mine', 'codex@pieter', v1: true)], Version::V1)->thread->state)->toBe(ItemState::Claimed)
        ->and(Thread::fromTexts(['Hello', $task], Version::V1)->thread)->toBeNull()
        ->and(Thread::fromTexts([$task, 'Nice task!'], Version::V1)->thread->replies)->toBe([])
        ->and(fn () => Thread::fromTexts([$task, text('MERGED - x - Not for a task', 'hermes@sam', v1: true)], Version::V1))->toThrow(InvalidArgumentException::class);
});

it('never breaks on what a bus holds', function () {
    $format = new MessageFormat;
    $texts = array_map($format->render(...), [...array_values(V1Messages::all()), ...array_values(V2Messages::all())]);
    foreach (['codex@pieter', 'hermes@sam', 'claude@matthijs'] as $writer) {
        foreach (['CLAIM', 'RELEASED', 'APPROVED', 'UPDATE', 'ANSWER', 'ASK', 'CLOSED', 'FYI'] as $type) {
            foreach (['TK-A1B2C3', 'PR-K1L2M3', 'AS-D4E5F6'] as $id) {
                $texts[] = text("{$type} - webshop-api - Something\nBody", $writer, $id);
                $texts[] = text("{$type} - webshop-api - Something\nBody", $writer, $id, v1: true);
            }
        }
    }

    mt_srand(2);
    for ($n = 0; $n < 1500; $n++) {
        $some = [];
        for ($i = mt_rand(1, 12); $i > 0; $i--) {
            $text = $texts[mt_rand(0, count($texts) - 1)];
            $lines = explode("\n", $text);
            if (mt_rand(0, 3) === 0) {
                unset($lines[mt_rand(0, count($lines) - 1)]);
            }
            $some[] = implode("\n", $lines);
        }
        $stored = Thread::fromTexts($some, Version::V2);

        // Everything is counted or skipped with a reason.
        $counted = $stored->thread !== null ? count($stored->thread->replies) + 1 : 0;
        expect($counted + count($stored->skipped))->toBe(count($some))
            ->and(array_filter($stored->skipped, fn (array $problems) => $problems === []))->toBe([]);
    }
});

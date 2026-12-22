<?php

declare(strict_types=1);

/**
 * Records what aibus 0.5.0 answers to many right and wrong texts, for tests/Unit/V1/SameAsAibusTest.php:
 *
 *     php tests/Fixtures/make-v1-answers.php <a checkout of ai-bus-mcp at tag 0.5.0> > tests/Fixtures/v1-answers.json
 *
 * Only run again when the texts change; version 1 itself stays as it is.
 */

use App\Aibus\Standard\V1\BusChecks;
use App\Aibus\Standard\V1\BusKind;
use App\Aibus\Standard\V1\MessageFormat;
use App\Aibus\Standard\V1\Thread;
use Tests\Support\StandardFixtures;

require $argv[1].'/vendor/autoload.php';

mt_srand(20261222);
$format = new MessageFormat;
$checks = new BusChecks;

// The texts: every made-up message, and each of them broken in many ways.
$texts = ['', 'Hello all', '🤖', '🤖 ', '🤖 NOPE - x - y', '🤖 FYI', '🤖 CHECK IN', "🤖 JOINED - Claude\n", '🤖 LEFT - claude@matthijs - Bye'];
foreach (StandardFixtures::all() as $message) {
    $text = $format->render($message);
    $lines = explode("\n", $text);
    $texts[] = $text;
    $texts[] = str_replace("\n", "\r\n", $text)."\n\n";
    $texts[] = str_replace(' - ', ' -- ', $text);
    $texts[] = preg_replace('/ - [^-]+/', '', $text, 1);
    $texts[] = preg_replace('/webshop-api/', 'Webshop Api', $text, 1);
    $texts[] = preg_replace('/ - webshop-api/', '', $text, 1);
    $texts[] = preg_replace('/- [A-Z]{2}-[A-Z0-9]{6}$/', '- PR-K1L2M3', $text);
    $texts[] = preg_replace('/- [A-Z]{2}-[A-Z0-9]{6}$/', '- TK-abc', $text);
    $texts[] = $text.' - ABMS V2';
    $texts[] = $text."\n\nABMS V2";
    foreach (array_keys($lines) as $i) {
        $texts[] = implode("\n", array_diff_key($lines, [$i => true]));
        $texts[] = implode("\n", [...array_slice($lines, 0, $i + 1), ...array_slice($lines, $i)]);
    }
    foreach (['ADDRESSED TO: codex@pieter', 'ADDRESSED TO: nobody', "REFS:\n- not a ref", "REFS:\n- https://example.com/1", "CLAIMS:\n- TK-A1B2C3", 'REVIEWERS: 2', 'My password is hunter2secret', ''] as $extra) {
        $texts[] = implode("\n", [$lines[0], $extra, ...array_slice($lines, 1)]);
        $texts[] = implode("\n", [...array_slice($lines, 0, -2), $extra, ...array_slice($lines, -2)]);
    }
}
$texts[] = $format->render(StandardFixtures::task())."\n".str_repeat('x', 10);
$texts[] = "🤖 TASK - x - Long\n".str_repeat('é', 3001)."\n\nSIGNED BY: Matthijs's Claude (claude@matthijs) - TK-A1B2C3";
$texts = array_values(array_unique($texts));

$read = [];
foreach ($texts as $text) {
    $parsed = $format->parse($text);
    $read[] = [
        'text' => $text,
        'compliance' => $parsed->compliance->name,
        'problems' => $parsed->problems,
        'written' => $parsed->message !== null ? $format->render($parsed->message) : null,
        'local' => $parsed->message !== null ? $checks->check($parsed->message, BusKind::Local) : null,
        'remote' => $parsed->message !== null ? $checks->check($parsed->message, BusKind::Remote, null, 3) : null,
    ];
}

// The threads: random replies by random writers, each one's problems and the state after it.
$writers = ['claude@matthijs', 'codex@pieter', 'hermes@sam', 'user@matthijs'];
$types = ['CLAIM', 'UPDATE', 'ASK', 'ANSWER', 'DONE', 'FAILED', 'RELEASED', 'FYI', 'CLOSED', 'APPROVED', 'REQUEST CHANGES', 'MERGED', 'CHECK IN', 'TASK'];
$likely = [
    'TK' => ['CLAIM', 'CLAIM', 'UPDATE', 'ASK', 'ANSWER', 'DONE', 'RELEASED', 'FYI', 'CLOSED'],
    'AS' => ['ANSWER', 'FYI', 'CLOSED'],
    'FY' => ['FYI', 'CLOSED'],
    'PR' => ['APPROVED', 'REQUEST CHANGES', 'UPDATE', 'MERGED', 'CLOSED'],
    'CK' => ['CHECK IN', 'FYI'],
];
$openings = [StandardFixtures::task(), StandardFixtures::openTask(), StandardFixtures::ask(), StandardFixtures::fyi(), StandardFixtures::pr(), StandardFixtures::checkInRequest()];
$threads = [];
for ($n = 0; $n < 240; $n++) {
    $opening = $openings[$n % count($openings)];
    $thread = Thread::open($opening);
    $prefix = substr((string) $opening->id, 0, 2);
    $steps = [];
    for ($i = 0; $i < 9; $i++) {
        $type = mt_rand(0, 9) === 0 ? $types[mt_rand(0, count($types) - 1)] : $likely[$prefix][mt_rand(0, count($likely[$prefix]) - 1)];
        $writer = $writers[mt_rand(0, 3)];
        $to = $type === 'REQUEST CHANGES' ? $writers[mt_rand(0, 4) === 0 ? 1 : 0] : null;
        $id = mt_rand(0, 24) === 0 ? 'TK-ZZZZZZ' : (string) $opening->id;
        $text = "🤖 {$type}".($type === 'CHECK IN' ? '' : ' - webshop-api - Something to say').($to !== null ? "\nADDRESSED TO: {$to}" : '')
            .($type === 'CHECK IN' ? '' : "\nThe body.")."\n\nSIGNED BY: Name ({$writer}) - {$id}";
        $reply = $format->parse($text)->message;
        $problems = $thread->problemsFor($reply);
        if ($problems === []) {
            $thread = $thread->with($reply);
        }
        $steps[] = [
            'text' => $text,
            'problems' => $problems,
            'checked' => $checks->check($reply, BusKind::Local, $thread),
            'state' => $thread->state->value,
            'holder' => $thread->holder !== null ? (string) $thread->holder : null,
            'askOpen' => $thread->askOpen,
            'finished' => $thread->isFinished(),
        ];
    }
    $threads[] = ['opening' => $format->render($opening), 'steps' => $steps];
}

echo json_encode(['read' => $read, 'threads' => $threads], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";

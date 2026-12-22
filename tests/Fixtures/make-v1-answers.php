<?php

declare(strict_types=1);

/**
 * Records what aibus 0.5.0 answers to many right and wrong texts, for tests/Unit/V1/SameAsAibusTest.php:
 *
 *     php tests/Fixtures/make-v1-answers.php <a checkout of ai-bus-mcp at tag 0.5.0> > tests/Fixtures/v1-answers.json
 *
 * Only run again when the texts change; version 1 itself stays as it is.
 */

use App\Aibus\Standard\V1\AgentId;
use App\Aibus\Standard\V1\BusChecks;
use App\Aibus\Standard\V1\BusKind;
use App\Aibus\Standard\V1\Message;
use App\Aibus\Standard\V1\MessageFormat;
use App\Aibus\Standard\V1\MessageId;
use App\Aibus\Standard\V1\MessageType;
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
$signed = "\n\nSIGNED BY: Name (claude@matthijs) - ";
$texts = [
    ...$texts,
    "🤖 TASK - x - Old line ends\rBody\r\rSIGNED BY: Name (claude@matthijs) - TK-A1B2C3",
    "🤖  TASK  - x - Spaces around the type\nBody{$signed}TK-A1B2C3",
    "🤖 FYI - Not a project - Something to read{$signed}FY-G7H8J9",
    "🤖 FYI - staging - down until 14:00{$signed}FY-G7H8J9",
    "🤖 TASK - x - Spaces in the body\n  Body  {$signed}TK-A1B2C3",
    "🤖 TASK - x - The same wrong ref twice\nBody\nREFS:\n- no ref\n- no ref{$signed}TK-A1B2C3",
    "🤖 TASK - x - A dot in the name\nADDRESSED TO: codex@jan.de-vries_1\nBody{$signed}TK-A1B2C3",
    "🤖 TASK - x - Refs\nBody\nREFS:\n- MY_PROJ-12 - A - title - https://example.com/1\n- repo:a/b.php#3 - https://example.com/2\n- repo - https://example.com/3{$signed}TK-A1B2C3",
];
foreach ([
    'AKIAABCDEFGHIJKLMNOP', 'ghp_abcdefghijklmnopqrstuvwxyz0123456789', 'github_pat_abcdefghijklmnopqrstuvwxyz', 'sk-abcdefghijklmnopqrstuvwxyz',
    'xoxb-1234567890-abc', 'eyJhbGciOiJIUzI1.eyJzdWIiOiIxMjM0.abc', '-----BEGIN PRIVATE KEY-----', 'https://me:secret@example.com', 'api_key=abcdef123',
    'access token is abcdef123', 'The password is in 1Password',
] as $secret) {
    $texts[] = "🤖 TASK - x - A secret or not\nUse {$secret} here.{$signed}TK-A1B2C3";
}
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

// Messages built in code: what no text can hold.
$specs = [
    ['type' => 'TASK', 'project' => 'x', 'tldr' => 'A task', 'body' => 'Body', 'signer' => 'claude@matthijs', 'id' => 'TK-A1B2C3', 'claims' => ['TK-Q7W8E9']],
    ['type' => 'TASK', 'project' => 'x', 'tldr' => "Two\nlines", 'body' => 'Body', 'signer' => 'claude@matthijs', 'id' => 'TK-A1B2C3'],
    ['type' => 'TASK', 'project' => 'x', 'tldr' => 'A task', 'agent' => 'codex@pieter', 'body' => 'Body', 'signer' => 'claude@matthijs', 'id' => 'TK-A1B2C3'],
    ['type' => 'TASK', 'project' => 'x', 'tldr' => '', 'body' => " \n ", 'signer' => 'claude@matthijs', 'id' => 'TK-A1B2C3'],
    ['type' => 'TASK', 'project' => 'x', 'tldr' => 'A task', 'body' => "\n\nBody\n\n"],
    ['type' => 'CHECK IN', 'project' => 'x', 'signer' => 'codex@pieter', 'id' => 'CK-H4J5K6'],
    ['type' => 'JOINED', 'project' => 'x', 'agent' => 'codex@pieter', 'signer' => 'codex@pieter'],
    ['type' => 'JOINED', 'to' => 'codex@pieter', 'agent' => 'codex@pieter', 'id' => 'TK-A1B2C3'],
    ['type' => 'LEFT', 'agent' => 'codex@pieter', 'tldr' => 'Hi'],
];
$built = [];
foreach ($specs as $spec) {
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
    $built[] = ['message' => $spec, 'written' => $format->render($message), 'problems' => $checks->check($message, BusKind::Local)];
}

// The threads: some told step by step (a type and its writer), then random replies by random writers, each one's problems and the state after it.
$writers = ['claude@matthijs', 'codex@pieter', 'hermes@sam', 'user@matthijs', 'codex@matthijs', 'user@pieter'];
$types = ['CLAIM', 'UPDATE', 'ASK', 'ANSWER', 'DONE', 'FAILED', 'RELEASED', 'FYI', 'CLOSED', 'APPROVED', 'REQUEST CHANGES', 'MERGED', 'CHECK IN', 'TASK'];
$likely = [
    'TK' => ['CLAIM', 'CLAIM', 'UPDATE', 'ASK', 'ANSWER', 'DONE', 'RELEASED', 'FYI', 'CLOSED'],
    'AS' => ['ANSWER', 'FYI', 'CLOSED'],
    'FY' => ['FYI', 'CLOSED'],
    'PR' => ['APPROVED', 'REQUEST CHANGES', 'UPDATE', 'MERGED', 'CLOSED'],
    'CK' => ['CHECK IN', 'FYI'],
];
$openings = [StandardFixtures::task(), StandardFixtures::openTask(), StandardFixtures::ask(), StandardFixtures::fyi(), StandardFixtures::pr(), StandardFixtures::checkInRequest()];
$told = [
    [1, 'CLAIM codex@pieter', 'ASK codex@pieter', 'RELEASED codex@pieter', 'ANSWER claude@matthijs', 'CLAIM hermes@sam', 'ASK hermes@sam', 'ANSWER codex@pieter', 'ASK hermes@sam'],
    [1, 'CLAIM codex@pieter', 'ASK codex@pieter', 'DONE codex@pieter', 'ANSWER claude@matthijs', 'FYI hermes@sam', 'CLOSED claude@matthijs'],
    [1, 'CLAIM codex@pieter', 'ASK codex@pieter', 'CLOSED user@pieter', 'CLOSED codex@matthijs', 'CLOSED user@matthijs', 'FYI hermes@sam'],
    [4, 'CLOSED user@pieter', 'CLOSED codex@matthijs', 'APPROVED user@matthijs', 'MERGED hermes@sam', 'APPROVED codex@pieter'],
    [2, 'ANSWER claude@matthijs', 'CLOSED user@matthijs', 'ANSWER codex@pieter'],
    [5, 'CHECK IN codex@matthijs', 'CHECK IN codex@pieter', 'CHECK IN codex@pieter'],
];

$threads = [];
$run = function (int $opening, Closure $next) use ($openings, $format, $checks, &$threads): void {
    $opening = $openings[$opening];
    $thread = Thread::open($opening);
    $steps = [];
    while (($step = $next($opening)) !== null) {
        [$type, $writer, $to, $id] = $step;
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
};

foreach ($told as $story) {
    $opening = array_shift($story);
    $run($opening, function (Message $opening) use (&$story): ?array {
        $step = array_shift($story);
        if ($step === null) {
            return null;
        }
        $at = (int) strrpos($step, ' ');

        return [substr($step, 0, $at), substr($step, $at + 1), null, (string) $opening->id];
    });
}

for ($n = 0; $n < 180; $n++) {
    $left = 9;
    $run($n % count($openings), function (Message $opening) use (&$left, $types, $likely, $writers): ?array {
        if ($left-- === 0) {
            return null;
        }
        $some = $likely[substr((string) $opening->id, 0, 2)];
        $type = mt_rand(0, 9) === 0 ? $types[mt_rand(0, count($types) - 1)] : $some[mt_rand(0, count($some) - 1)];
        $writer = $writers[mt_rand(0, count($writers) - 1)];

        return [$type, $writer, $type === 'REQUEST CHANGES' ? $writers[mt_rand(0, 4) === 0 ? 1 : 0] : null, mt_rand(0, 24) === 0 ? 'TK-ZZZZZZ' : (string) $opening->id];
    });
}

echo json_encode(['read' => $read, 'built' => $built, 'threads' => $threads], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";

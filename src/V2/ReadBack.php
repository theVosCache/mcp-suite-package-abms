<?php

declare(strict_types=1);

namespace TheVosCache\McpSuite\Abms\V2;

use TheVosCache\McpSuite\Abms\Message;

/**
 * Writes a message, reads it back and says when it became another message: a body can hold lines that read as an
 * addressee or as refs.
 */
final class ReadBack
{
    /**
     * @return list<string> why the text of this message does not say what the message says; empty when it does
     */
    public static function problems(Message $message, MessageFormat $format = new MessageFormat): array
    {
        $parsed = $format->parse($format->render($message));
        $sent = self::parts($message);
        $read = $parsed->message !== null ? self::parts($parsed->message) : [];

        $different = [];
        foreach ($sent as $part => $value) {
            if (($read[$part] ?? null) !== $value) {
                $different[] = $part;
            }
        }
        if ($different === [] && $parsed->followsStandard()) {
            return [];
        }

        return [match (true) {
            $message->addressedTo === null && str_starts_with($sent['body'], 'ADDRESSED TO: ') => 'The body starts with ADDRESSED TO:, so it would be read as the addressee. Start the body with another line, or give the addressee on its own.',
            $message->refs === [] && preg_match('/(^|\n)REFS:(\n- [^\n]*)+$/D', $sent['body']) === 1 => 'The body ends with a REFS: list, so it would be read as the refs. Give them as refs, or end the body with another line.',
            default => 'This message would be read back differently: '.implode(', ', $different !== [] ? $different : $parsed->problems).'. Rephrase it.',
        }];
    }

    /**
     * The parts of a message as text. Line ends, and empty lines around the body, are not part of what it says.
     *
     * @return array{type: string, project: string, tldr: string, agent: string, addressee: string, reviewers: string, body: string, refs: string, claims: string, writer: string, id: string}
     */
    private static function parts(Message $message): array
    {
        $refs = '';
        foreach ($message->refs as $ref) {
            $refs .= $ref->kind->name.' '.$ref->render()."\n";
        }

        return [
            'type' => $message->type->value,
            'project' => (string) $message->project,
            'tldr' => (string) $message->tldr,
            'agent' => (string) $message->agent,
            'addressee' => (string) $message->addressedTo,
            'reviewers' => (string) $message->reviewers,
            'body' => trim($message->body) !== '' ? trim(str_replace("\r\n", "\n", $message->body), "\n") : '',
            'refs' => $refs,
            'claims' => implode(' ', $message->claims),
            'writer' => (string) $message->signer,
            'id' => (string) $message->id,
        ];
    }
}

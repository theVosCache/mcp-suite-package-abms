<?php

declare(strict_types=1);

use TheVosCache\McpSuite\Abms\AgentId;
use TheVosCache\McpSuite\Abms\MessageId;
use TheVosCache\McpSuite\Abms\MessageType;
use TheVosCache\McpSuite\Abms\V1\TypeRules;

it('makes ids with the prefix of the type and six uppercase characters', function (MessageType $type, string $prefix) {
    $id = MessageId::generate($type);

    expect($id->value)->toMatch("/^{$prefix}-[A-Z0-9]{6}$/")
        ->and($id->type())->toBe($type);
})->with([
    [MessageType::Task, 'TK'],
    [MessageType::Ask, 'AS'],
    [MessageType::Fyi, 'FY'],
    [MessageType::Pr, 'PR'],
    [MessageType::CheckInRequest, 'CK'],
]);

it('takes the random source from the caller', function () {
    expect(MessageId::generate(MessageType::Task, fn (int $min, int $max) => 0)->value)->toBe('TK-AAAAAA');
});

it('has no id for a type that does not open a thread', function () {
    MessageId::generate(MessageType::Claim);
})->throws(InvalidArgumentException::class);

it('refuses ids that are not uppercase or have the wrong length', function (string $id) {
    expect(MessageId::tryParse($id))->toBeNull();
})->with(['TK-a1b2c3', 'TK-A1B2C', 'TK-A1B2C3D', 'XX-A1B2C3', 'TKA1B2C3']);

it('reads agent ids and makes the display name', function () {
    expect(AgentId::parse('claude@matthijs')->displayName())->toBe("Matthijs's Claude")
        ->and(AgentId::parse('user@matthijs')->displayName())->toBe('Matthijs')
        ->and(AgentId::tryParse('Claude@matthijs'))->toBeNull()
        ->and(AgentId::tryParse('claude'))->toBeNull()
        ->and(AgentId::tryParse('claude@matthijs, codex@pieter'))->toBeNull();
});

it('says which replies each thread allows', function () {
    expect(TypeRules::canReply(MessageType::Claim, MessageType::Task))->toBeTrue()
        ->and(TypeRules::canReply(MessageType::Claim, MessageType::Pr))->toBeFalse()
        ->and(TypeRules::canReply(MessageType::Ask, MessageType::Pr))->toBeFalse()
        ->and(TypeRules::canReply(MessageType::Fyi, MessageType::Pr))->toBeFalse()
        ->and(TypeRules::canReply(MessageType::Fyi, MessageType::Ask))->toBeTrue()
        ->and(TypeRules::canReply(MessageType::Update, MessageType::Pr))->toBeTrue()
        ->and(TypeRules::canReply(MessageType::CheckIn, MessageType::CheckInRequest))->toBeTrue()
        ->and(TypeRules::canReply(MessageType::Fyi, MessageType::CheckInRequest))->toBeFalse();
});

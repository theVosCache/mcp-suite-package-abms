# CLAUDE.md

## What this is
`thevoscache/mcp-suite-abms`, the AI Bus Messaging Standard (ABMS) as code, used by aibus and the aibus relay server.
Part of the mcp-suite workspace (`../../`, `theVosCache/mcp-suite-workspace`). Its plan is `../../docs/plan/abms.md`, its
build plan `../../docs/packages/build_plan/abms/`. The suite's rules are in `../../docs/code_standards.md`.

The text of the standard is in the aibus repository: `docs/standard/v1/` and `docs/standard/v2/`. The text decides: a rule in
the code comes from it. Where the text does not say it, ask the user; do not decide it in code.

## Working rules (from the user)
- Commit and push only when asked. Conventional Commit messages.
- Short, plain answers. Say what was verified and what was not.
- Test driven: the test first, and seen to fail.
- **Version 1 stays as it is**, its faults included (user, 2026-12-22): it behaves exactly as in aibus 0.5.0.

## Commands
- `./vendor/bin/pest` and `composer check` (Pint, PHPStan level 8, Rector as a dry run) must pass before anything is
  reported as done. CI runs both on PHP 8.3, 8.4 and 8.5.
- `./vendor/bin/pint` formats; `./vendor/bin/rector` applies Rector's changes (never in CI).

## Conventions
- Plain PHP: no framework, files, database, network, clock or settings in `src/` (a test checks it). What a check needs to
  know about the bus is passed in.
- PHP 8.3 to 8.5: `config.platform.php` is 8.3.0. `declare(strict_types=1)` in every file, `final` classes (tests check
  both).
- Problems are plain sentences for the AI that wrote the message.
- Test messages are made up, never copied from a real channel.
- Releases: move `[Unreleased]` in `CHANGELOG.md` to a version section, commit, tag (`0.1.0`); the release workflow
  publishes it.

# Changelog

All notable changes to this package. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/);
versions follow [semantic versioning](https://semver.org/).

## [Unreleased]

## [0.2.0] - 2026-12-22

The first release, with version 1 and version 2 of the standard. There is no 0.1.0.

### Added
- Version 1 of the standard, moved from aibus 0.5.0 without a change in behaviour: `MessageFormat`, `Thread`, `BusChecks` and
  what they need, with the rules in `V1\`.
- `Testing\V1Messages`: made-up messages, one per type, for the tests of aibus and the relay.
- Version 2 of the standard:
  - The version tag on the last line (`ABMS V2`); a text in a version that is not known says so.
  - `REVIEWERS:` on a PR, and review places: `CLAIM` and `RELEASED` in a PR thread, `Thread::$reviewers`, `reviewersWanted()`,
    `freePlaces()` and `holdsPlace()`.
  - Who ends a PR, how an ASK is closed, one project name per thread, a `CLOSED` without a project name in the thread of an
    FYI without one, and no `FAILED`.
  - `BusChecks` reads back what it writes, so a body cannot turn into an addressee or refs.
- Threads that start in version 1 and go on in version 2 (`Thread::open($message, Version::V2)`).
- `Thread::fromTexts()`: a thread from what a bus holds. On version 2 it skips and lists what does not count.
- `Message::inVersion()` and `Testing\V2Messages`.
- `ParsedMessage::writer()` and `threadId()`, also for a message of an unknown type or version.

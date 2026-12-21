# ChangeLog

All notable changes are documented in this file using the [Keep a CHANGELOG](http://keepachangelog.com/) principles.

## [14.7.0] - 2026-MM-DD

### Added

#### Data Collection and Data Processing

* A code coverage driver can describe a branch in terms of the source code. The data for a branch has an optional `source` element with the offsets of the first byte of the code that the branch belongs to and of the first byte after it (`start` and `end`), the condition of an `if` statement, for instance, and a name for the outcome that the branch stands for (`outcome`), `true` or `false`, for instance. Branches of a file with the same offsets are the outcomes of the same decision. Xdebug does not provide this information

### Changed

#### Serialization and Merging

* Serialized code coverage data stores how a code coverage driver describes a branch in terms of the source code. Code coverage data that was serialized by an earlier version cannot be read: a `VersionMismatchException` is thrown

[14.7.0]: https://github.com/sebastianbergmann/php-code-coverage/compare/14.6.4...main

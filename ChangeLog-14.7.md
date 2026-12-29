# ChangeLog

All notable changes are documented in this file using the [Keep a CHANGELOG](http://keepachangelog.com/) principles.

## [14.7.3] - 2026-12-29

### Fixed

* When the name of a data set contains a line that begins with `END_OF_COVERAGE_SERIALIZATION`, the file that code coverage data is serialized to cannot be loaded or code that is contained in the name is executed when the file is loaded
* When the name of a source file contains a character that has a special meaning in HTML, such as `"`, links between the pages for this file in the HTML report do not work or JavaScript code that is contained in the name is executed when such a page is opened
* When the name of a source file or directory contains a colon, links to it in the HTML report do not work or, when the name begins with `javascript:`, execute code that is contained in the name

## [14.7.2] - 2026-12-25

### Fixed

* Branch coverage and path coverage collected using Xdebug included an edge and paths for each `foreach` loop that cannot be taken when an array is iterated: a method with such a loop could not reach 100% path coverage and was always reported as partially covered in the JSONL report

## [14.7.1] - 2026-12-25

### Fixed

* `unserialize(): Error at offset` warning is triggered when a process reads a result of the static analysis from the cache while another process writes it

## [14.7.0] - 2026-12-22

### Added

#### Data Collection and Data Processing

* A code coverage driver can describe a branch in terms of the source code. The data for a branch has an optional `source` element with the offsets of the first byte of the code that the branch belongs to and of the first byte after it (`start` and `end`), the condition of an `if` statement, for instance, and a name for the outcome that the branch stands for (`outcome`), `true` or `false`, for instance. Branches of a file with the same offsets are the outcomes of the same decision. Xdebug does not provide this information

#### Report Generation

* The view for branch coverage of the HTML report shows the code and the outcome of a branch that the code coverage driver describes in terms of the source code (`$a > 0: false`, for example)
  * Next to the line of such a branch, it shows which outcomes of the code were taken. The popover of the line lists them
  * The "Branches" section has an "Outcome" column for a method or function with such a branch
* The JSONL report lists the outcomes that were not taken for the branches that the code coverage driver describes in terms of the source code: `branches` of a symbol has an `uncoveredOutcomes` key with the line (`line`), the code (`code`), and the outcome (`outcome`) of each of them, in the order of the source code. The key is left out when there is no such outcome

### Changed

#### Serialization and Merging

* The code coverage driver is no longer serialized when a `CodeCoverage` object is serialized, for instance by the child process of a test that is run in a separate process: a driver therefore does not have to be serializable. An object that was unserialized can be merged and reported, but a `CodeCoverageCannotBeCollectedException` is thrown when it is used to collect code coverage
* Serialized code coverage data stores how a code coverage driver describes a branch in terms of the source code. Code coverage data that was serialized by an earlier version cannot be read: a `VersionMismatchException` is thrown

### Fixed

* [#1446](https://github.com/sebastianbergmann/php-code-coverage/pull/1446): First line of the condition of an `if` or `elseif` statement is reported as not covered when the condition spans multiple lines, PHP attributes no code to that line, and the executable lines are determined from the syntax

[14.7.3]: https://github.com/sebastianbergmann/php-code-coverage/compare/14.7.2...14.7.3
[14.7.2]: https://github.com/sebastianbergmann/php-code-coverage/compare/14.7.1...14.7.2
[14.7.1]: https://github.com/sebastianbergmann/php-code-coverage/compare/14.7.0...14.7.1
[14.7.0]: https://github.com/sebastianbergmann/php-code-coverage/compare/14.6.4...14.7.0

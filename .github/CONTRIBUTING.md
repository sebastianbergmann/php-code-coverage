# Contributing to `phpunit/php-code-coverage`

## Welcome!

We look forward to your contributions! Here are some examples how you can contribute:

* [Report a bug](https://github.com/sebastianbergmann/php-code-coverage/issues/new)
* [Send a pull request to fix a bug](https://github.com/sebastianbergmann/php-code-coverage/pulls)


## We have a Code of Conduct

Please note that this project is released with a [Code of Conduct](CODE_OF_CONDUCT.md). By participating in this project you agree to abide by its terms.

We reserve the right to remove, edit, or reject comments, commits, code, issues, and other contributions that are not aligned with this Code of Conduct.


## The Contributor Pledge

The [Contributor Pledge](https://contributorpledge.com/) is a public commitment to respect maintainers' time and attention when contributing to Open Source. Sebastian Bergmann is a signatory of the pledge.

We encourage you to read the pledge and to consider signing it before you contribute to this project.


## Use of LLM-based coding assistants

This project does not ban the use of LLM-based coding assistants. What it does require is that a human is accountable for every contribution: you have understood and verified what you submit, you open issues and pull requests yourself and speak for yourself in them, and you disclose how an LLM-based coding assistant was used.

[PHPUnit's rules for the use of LLM-based coding assistants](https://github.com/sebastianbergmann/phpunit/blob/main/.github/CONTRIBUTING.md#use-of-llm-based-coding-assistants) apply to this project as well. Issues and pull requests that break these rules will be closed without review.


## Any contributions you make will be under the BSD-3-Clause licence

When you submit code changes, your submissions are understood to be under the same [BSD-3-Clause licence](https://github.com/sebastianbergmann/php-code-coverage/blob/main/LICENSE) that covers the project. By contributing to this project, you agree that your contributions will be licensed under its BSD-3-Clause licence.

Only submit a pull request with your own original code. Do not submit a pull request containing code which you have largely copied from another project, unless you wrote the respective code yourself. Copyright infringements will not be tolerated and are handled under this project's [Code of Conduct](CODE_OF_CONDUCT.md).


## Bug reports

In your bug report, please provide the following:

* A quick summary and/or background
* Steps to reproduce, with sample code if you can
* What you expected would happen
* What actually happens

Please post code and output as text ([using proper markup](https://docs.github.com/en/get-started/writing-on-github/getting-started-with-writing-and-formatting-on-github/basic-writing-and-formatting-syntax)). Do not post screenshots of code or output.

The library that is developed in this repository is a first-party dependency of [PHPUnit](https://github.com/sebastianbergmann/phpunit). Support for this library follows the [support for the version of PHPUnit that uses a specific version of this library](https://phpunit.de/supported-versions.html).

Please do not report a bug for a version of this library that is no longer supported. Please do not report a bug if you are using a version of PHP that is not supported by the version of this library you are using.


## Pull requests

1. Fork the repository.
2. Create your branch from the oldest supported branch that is affected by the bug if you plan to fix a bug; create your branch from `main` if you plan to implement new functionality or change existing code significantly.
3. Implement your change and add tests for it.
4. Send the pull request.

We will not accept a pull request when its changes violate this project's coding guidelines, do not pass static analysis, or break the test suite. All three are checked automatically for every pull request.

Please make sure you have [set up your username and email address](https://git-scm.com/book/en/v2/Getting-Started-First-Time-Git-Setup) for use with Git. The commit history of a project should show who made a change, not a placeholder such as `root <root@localhost>`.

We are trying to keep backwards compatibility breaks to an absolute minimum. Please take this into account when proposing changes.

Due to time constraints, we are not always able to respond as quickly as we would like. Please do not take delays personal and feel free to remind us if you feel that we forgot to respond.

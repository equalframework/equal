# Code coverage

Code coverage shows which executable framework lines run during the automated test suite. In the eQual repository, coverage is a continuous-integration quality signal: it helps identify framework code that has no automated regression protection.

Coverage is not a measure of test quality. A line can be executed without its behavior being meaningfully asserted, and important edge cases can remain untested even when the percentage is high. Review the assertions and scenarios as well as the reported number.

## Current coverage policy

In CircleCI, open the optional `test_php_8_3_with_code_coverage` workflow and approve `approve_code_coverage` to start the `php_8-3` job. The job installs Xdebug and the Composer coverage library, then runs all tests from the `core` package with line coverage enabled. The job fails when total framework coverage is below `80%`.

The regular `build_and_test` workflow runs independently. Local coverage can use any eQual-supported PHP version that is compatible with Xdebug and the coverage library.

| Setting | Value |
| --- | --- |
| PHP job | `php_8-3` |
| Coverage driver | Xdebug |
| Coverage library | `phpunit/php-code-coverage:9.2.29` |
| Test command | `php run.php --do=test_package --package=core --scope=*` |
| Included source | `lib/equal/` |
| Minimum coverage | `80%` |
| HTML report | `cache/coverage/index.html` |
| Numeric result | `cache/coverage/percentage.txt` |

The `packages/` directory is exercised by the tests but is not included in the percentage. The reported value therefore represents framework library coverage, not coverage of every PHP file in the repository.

The source of truth for the job is [`.circleci/config.yml`](https://github.com/equalframework/equal/blob/master/.circleci/config.yml). See [CI/CD for the eQual repository](ci-cd.md) for the complete validation pipeline.

## How collection works

CircleCI prepends [`.circleci/coverage.php`](https://github.com/equalframework/equal/blob/master/.circleci/coverage.php) to the normal eQual test command.

The helper performs the following operations:

1. loads the Composer autoloader for `phpunit/php-code-coverage`;
2. configures a filter that includes `lib/equal/`;
3. selects the available line-coverage driver;
4. starts coverage before `run.php` executes;
5. registers a shutdown function;
6. stops coverage and creates the HTML report during shutdown;
7. calculates the percentage from executed and executable lines.

The shutdown function is important because an eQual test can terminate the process after a failure. The coverage report can still be finalized for the code that ran before termination.

The percentage is calculated as:

```text
executed executable lines / total executable lines * 100
```

When no executable line is found, the helper writes `0` rather than dividing by zero.

## Running coverage locally

Run coverage in a disposable development environment with a configured database. The test command can initialize or modify test data.

### Prerequisites

From the repository root, run `composer install` with development dependencies. The repository already declares `phpunit/php-code-coverage` as a development dependency and locks it to `9.2.29`. If the dependency is missing from your local checkout, add it with Composer.

```bash
composer require --dev phpunit/php-code-coverage:9.2.29
```

Install Xdebug for the PHP CLI and enable it in the CLI configuration. On Linux, add `zend_extension=xdebug.so` to the PHP configuration if Xdebug is installed and still needs to be loaded. Some official PHP Docker images do not include `xdebug.so`, so install Xdebug in the image before enabling it. Check that the CLI loads the extension with `php --ri xdebug`.

Initialize the database and package when the environment has not already been prepared:

```bash
./equal.run --do=test_db-connectivity
./equal.run --do=init_db
./equal.run --do=init_package --package=core --import=true
```

From the repository root, run the tests with Xdebug in coverage mode.

```bash
XDEBUG_MODE=coverage php -d auto_prepend_file=.circleci/coverage.php \
  run.php --do=test_package --package=core --scope='*'
```

### Reading the result

After the local run, open `cache/coverage/index.html` in a browser to inspect coverage by file and line. The total percentage is in `cache/coverage/percentage.txt`. If a test fails, check `log/equal.log`.

The HTML report and percentage file are generated artifacts. Do not commit them.

## CircleCI artifacts

CircleCI stores `cache/coverage/` as the `coverage` artifact of the PHP 8.3 job. The artifact is useful when the overall percentage changes or when a pull request adds untested framework branches.

To review a coverage change:

1. open the PHP 8.3 job in the optional coverage workflow for the pull request;
2. download or browse the `coverage` artifact;
3. open `index.html`;
4. locate files changed by the pull request;
5. inspect unexecuted lines and confirm whether they represent missing scenarios.

Coverage artifacts are associated with a CI job and can expire according to CircleCI retention settings.

## Adding meaningful coverage

Framework tests live under `packages/core/tests/`. Add tests to the scope closest to the behavior being changed and follow the repository's Arrange, Act, Assert, and Rollback structure:

- `arrange` creates the required fixtures;
- `act` executes the behavior under test;
- `assert` checks the observable result;
- `rollback` restores modified data or settings.

Cover both successful and rejected behavior where applicable. Keep each test focused on one behavior, and place the assertion in the test definition so reviewers can understand the protected contract without inspecting unrelated implementation code.

When a test changes global settings or persistent records, always restore them in `rollback`. Coverage must not depend on execution order or state left by an earlier test.

Run the core suite without coverage first because it provides faster feedback:

```bash
./equal.run --do=test_package --package=core --scope='*'
```

Then collect coverage to confirm that the relevant framework paths are exercised.

## Interpreting changes

A lower percentage is not automatically a regression, and an unchanged percentage does not prove that a change is safe. Use the report to answer more specific questions:

- Are newly added conditions exercised on both sides?
- Are errors and rejected operations covered as well as successful operations?
- Does a compatibility change run on the affected PHP versions?
- Does a test assert the public result rather than merely execute the implementation?
- Are lifecycle and database side effects verified and rolled back?

Do not add low-value execution solely to increase the percentage. Prefer tests that protect a documented contract or a previously observed regression.

## Troubleshooting

### No coverage driver is available

Confirm that Xdebug is loaded and that coverage mode is enabled:

```bash
php --ri xdebug
XDEBUG_MODE=coverage php --ri xdebug
```

### The coverage classes cannot be loaded

Check that `phpunit/php-code-coverage` is installed in the repository's `vendor/` directory. For a separate Composer installation such as the one in CircleCI, set `EQUAL_COVERAGE_AUTOLOAD` to that installation's `vendor/autoload.php`.

### The report is empty or unexpectedly low

Check that:

- tests actually ran rather than stopping during environment initialization;
- the database was reachable and the `core` package was initialized;
- `.circleci/coverage.php` was loaded with `auto_prepend_file`;
- the changed code is under `lib/equal/`, which is the configured coverage filter.

### CI fails at the threshold

Open the HTML artifact and identify the uncovered framework lines introduced or exposed by the change. Add focused regression tests when those lines represent supported behavior. If the coverage scope or threshold itself must change, update `.circleci/config.yml`, `.circleci/coverage.php`, and this page together.

# Code coverage

Code coverage shows which executable framework lines run during the automated test suite. In the eQual repository, coverage is a continuous-integration quality signal: it helps identify framework code that has no automated regression protection.

Coverage is not a measure of test quality. A line can be executed without its behavior being meaningfully asserted, and important edge cases can remain untested even when the percentage is high. Review the assertions and scenarios as well as the reported number.

## Current coverage policy

The CircleCI `php_8-3` job collects line coverage while running all tests from the `core` package. The job fails when total framework coverage is below `80%`.

PHP 8.3 is the runtime selected by the current CI policy; it is not an inherent requirement for collecting coverage. Local coverage can use another PHP version supported by eQual, provided that Xdebug and the selected `phpunit/php-code-coverage` version are compatible with that runtime. Use PHP 8.3 only when reproducing the CI coverage job exactly.

Coverage is collected only once in the PHP compatibility matrix:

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

1. loads the isolated `phpunit/php-code-coverage` autoloader;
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

Before collecting coverage:

- use a PHP version supported by eQual;
- install and enable Xdebug;
- configure a reachable test database;
- initialize the `core` package;
- install a coverage-library version compatible with the selected PHP runtime outside application dependencies.

The CI job uses PHP 8.3 and installs its pinned coverage library in a temporary directory. Reuse these exact versions only to reproduce CI behavior:

```bash
mkdir -p /tmp/equal-coverage-tools
COMPOSER_ALLOW_SUPERUSER=1 composer \
  --working-dir=/tmp/equal-coverage-tools \
  require --no-interaction --prefer-dist \
  phpunit/php-code-coverage:9.2.29
```

Initialize the database and package when the environment has not already been prepared:

```bash
./equal.run --do=test_db-connectivity
./equal.run --do=init_db
./equal.run --do=init_package --package=core --import=true
```

Then run the same instrumented test command as CI:

```bash
EQUAL_COVERAGE_AUTOLOAD=/tmp/equal-coverage-tools/vendor/autoload.php \
XDEBUG_MODE=coverage \
php -d auto_prepend_file=.circleci/coverage.php \
  run.php --do=test_package --package=core --scope='*'
```

If Xdebug is installed but is not loaded automatically, pass its extension explicitly using the path appropriate for the local PHP installation.

### Reading the result

After the command completes:

- open `cache/coverage/index.html` in a browser for file-by-file and line-by-line details;
- read `cache/coverage/percentage.txt` for the total percentage;
- inspect `log/equal.log` when the test command fails.

The HTML report and percentage file are generated artifacts. Do not commit them.

## CircleCI artifacts

CircleCI stores `cache/coverage/` as the `coverage` artifact of the PHP 8.3 job. The artifact is useful when the overall percentage changes or when a pull request adds untested framework branches.

To review a coverage change:

1. open the PHP 8.3 job for the pull request;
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

Verify that `EQUAL_COVERAGE_AUTOLOAD` points to the `vendor/autoload.php` created for `phpunit/php-code-coverage`.

### The report is empty or unexpectedly low

Check that:

- tests actually ran rather than stopping during environment initialization;
- the database was reachable and the `core` package was initialized;
- `.circleci/coverage.php` was loaded with `auto_prepend_file`;
- the changed code is under `lib/equal/`, which is the configured coverage filter.

### CI fails at the threshold

Open the HTML artifact and identify the uncovered framework lines introduced or exposed by the change. Add focused regression tests when those lines represent supported behavior. If the coverage scope or threshold itself must change, update `.circleci/config.yml`, `.circleci/coverage.php`, and this page together.

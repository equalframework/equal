# CI/CD for the eQual repository

This page describes the continuous integration pipeline used to validate changes to the eQual framework repository itself. It does not describe how an application built with eQual should be deployed.

The pipeline is implemented with CircleCI. Its source of truth is [`.circleci/config.yml`](https://github.com/equalframework/equal/blob/master/.circleci/config.yml). Supporting files are stored in the same directory:

- [`.circleci/phpstan.neon`](https://github.com/equalframework/equal/blob/master/.circleci/phpstan.neon) configures static analysis.
- [`.circleci/coverage.php`](https://github.com/equalframework/equal/blob/master/.circleci/coverage.php) starts and writes framework code coverage.

## Workflow overview

CircleCI runs `build_and_test` automatically and starts the PHP 8.3 coverage job after manual approval in `test_php_8_3_with_code_coverage`. The configuration has no branch or tag filters, so filtering, if any, is controlled outside the repository by the CircleCI project settings.

| Workflow | Job | PHP image | Database image | Test mode |
| --- | --- | --- | --- | --- |
| `build_and_test` | `php_8-4` | `cimg/php:8.4` | `mysql:5.7` | Full core tests |
| `build_and_test` | `php_8-5` | `cimg/php:8.5` | `mysql:5.7` | Full core tests |
| `build_and_test` | `php_8-6` | `cimg/php:8.6` | `mysql:5.7` | Full core tests |
| `test_php_8_3_with_code_coverage` | `php_8-3` | `cimg/php:8.3` | `mysql:5.7` | Full core tests with line coverage |

All jobs use `~/repo` as their working directory. MySQL is started as a secondary container with database `equal` and root password `test`.

## Validation sequence

Each matrix job executes the same setup and validation stages in this order:

1. Check out the repository.
2. Generate an eQual configuration from the defaults in `config/schema.json`.
3. Initialize filesystem permissions and verify the required directory structure.
4. Wait for MySQL and check database connectivity.
5. Initialize an empty database.
6. Initialize the `core` package and import its demo data.
7. Install PHPStan and run level 3 static analysis.
8. Run package consistency validation for `core`.
9. Run all tests from the `core` package.

The corresponding eQual commands are:

```bash
php run.php --do=core_config_generate
php run.php --do=init_fs
php run.php --do=test_fs-consistency
php run.php --do=test_db-connectivity
php run.php --do=init_db
php run.php --do=init_package --package=core --import=true
php run.php --do=test_package-consistency --level=error --package=core
php run.php --do=test_package --package=core --scope=*
```

The database and package initialization steps are intentional: CI validates the framework against a newly created database rather than relying on persistent state from an earlier build.

## Static analysis

Every PHP job installs the Composer development dependency `phpstan/phpstan:^2.3` and runs the same level 3 analysis.

```bash
vendor/bin/phpstan analyse \
  --no-progress \
  --level=3 \
  --memory-limit=-1 \
  --configuration=.circleci/phpstan.neon
```

The configuration:

- analyzes PHP code under `lib/` and `packages/`;
- bootstraps the framework through `eq.lib.php`;
- scans `run.php` so PHPStan knows about the CLI entry point;
- declares runtime constants whose values depend on the generated configuration;
- treats PHPDoc types as useful information, but not as certain runtime facts.

### Running PHPStan locally

Use PHP 8.3 or later on the CLI and Composer 2. Run the commands from the repository root. Check the active runtime with `php -v` and use the same PHP version as the CI job you want to reproduce. The PHPStan configuration loads `eq.lib.php`, which uses `config/schema.json` and reads `config/config.json` if present. The default eQual configuration is sufficient for standalone analysis, which can run without a database or Xdebug.

PHPStan is installed on demand in CircleCI. Install it locally as a development dependency, check the installed version, and run the same analysis.

On Linux, macOS, or WSL:

```bash
composer require --dev --no-interaction --prefer-dist 'phpstan/phpstan:^2.3'
vendor/bin/phpstan --version
vendor/bin/phpstan analyse --no-progress --level=3 --memory-limit=-1 --configuration=.circleci/phpstan.neon
```

On Windows with PowerShell, Composer's `~2.3` selects the same range as `^2.3` and avoids caret escaping in the Windows Composer launcher.

```powershell
composer require --dev --no-interaction --prefer-dist 'phpstan/phpstan:~2.3'
.\vendor\bin\phpstan.bat --version
.\vendor\bin\phpstan.bat analyse --no-progress --level=3 --memory-limit=-1 --configuration=.circleci/phpstan.neon
```

The install command updates `composer.json` and `composer.lock` in the checkout where you run it.

For a focused check, append the file or directory to analyze. For example, append `lib/equal` to limit analysis to framework code. Explicit paths replace the paths from the configuration. The full command scans `packages/` recursively, including PHP files in initialized application submodules and their nested dependencies. Use a checkout without initialized application submodules to match CI's file scope.

See the [PHPStan command-line guide](https://phpstan.org/user-guide/command-line-usage) and [Composer version constraints](https://getcomposer.org/doc/articles/versions.md) for additional options.

## Tests and package consistency

Before running tests, CI executes:

```bash
php run.php --do=test_package-consistency --level=error --package=core
```

This rejects structural and configuration errors in the `core` package. The test suite is then executed with `--scope=*`, which includes all declared core test scopes.

For more information about these controllers, see [Package utilities](../../operations/deployment-environment/package-utilities.md) and [Code coverage](code-coverage.md).

## Code coverage

The PHP 8.3 job collects coverage after manual approval. See [Code coverage](code-coverage.md) for the approval step and the local procedure.

The coverage stage:

1. installs and enables Xdebug;
2. installs `phpunit/php-code-coverage` in `/tmp/equal-coverage-tools` so coverage tooling is isolated from application dependencies;
3. prepends `.circleci/coverage.php` to the eQual test command;
4. measures line coverage for `lib/equal/`;
5. creates the HTML report in `cache/coverage/`;
6. writes the numeric result to `cache/coverage/percentage.txt`;
7. fails the job when coverage is below `80%`.

The coverage helper registers a shutdown function. This ensures that it still writes the report when the eQual test controller terminates the PHP process after a failed test.

CircleCI publishes `cache/coverage/` as the `coverage` artifact for the PHP 8.3 job. Open `index.html` from that artifact to inspect coverage by file and line.

## Failure artifacts

When a job fails, CircleCI copies `log/equal.log` to `/tmp/dumps` and stores that directory as an artifact. Start diagnosis with this server-side log when the command output alone does not explain the failure.

Coverage artifacts and failure logs are build artifacts; they are not committed to the repository.

## Reproducing CI locally

To reproduce the full workflow, use a disposable environment with a reachable MySQL instance and run the [validation sequence](#validation-sequence) from the repository root. After initializing the `core` package, [install and run PHPStan](#running-phpstan-locally). Then run the package consistency check and core tests.

To reproduce the optional coverage job, follow the [local coverage procedure](code-coverage.md#running-coverage-locally).

## CI versus deployment

Despite the conventional “CI/CD” name, the repository currently defines continuous integration only. A successful workflow:

- does not publish a release;
- does not build or push a production container image;
- does not deploy eQual to an environment;
- does not modify package or release versions.

Release and deployment procedures must therefore be initiated separately. Do not add credentials or deployment commands to the test jobs. A future deployment workflow should use a dedicated job, explicit branch or tag filters, protected contexts, and a documented rollback strategy.

## Updating the pipeline

When changing `.circleci/config.yml` or its supporting files:

- keep setup and validation order consistent across the PHP matrix unless a version-specific difference is documented;
- test the lowest supported PHP version and every newer version claimed as supported;
- keep static analysis before the test suite so inexpensive failures stop the job early;
- keep coverage tooling isolated from application dependencies;
- preserve failure-log collection;
- avoid scanning generated files, third-party dependencies, or initialized submodule dependencies;
- update this page when job names, supported versions, coverage thresholds, artifacts, or deployment behavior change.

All required jobs should be green before a pull request is merged.

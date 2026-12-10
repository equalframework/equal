# CI/CD for the eQual repository

This page describes the continuous integration pipeline used to validate changes to the eQual framework repository itself. It does not describe how an application built with eQual should be deployed.

The pipeline is implemented with CircleCI. Its source of truth is [`.circleci/config.yml`](https://github.com/equalframework/equal/blob/master/.circleci/config.yml). Supporting files are stored in the same directory:

- [`.circleci/phpstan.neon`](https://github.com/equalframework/equal/blob/master/.circleci/phpstan.neon) configures static analysis.
- [`.circleci/coverage.php`](https://github.com/equalframework/equal/blob/master/.circleci/coverage.php) starts and writes framework code coverage.

## Workflow overview

CircleCI runs the `build_and_test` workflow. The configuration has no branch or tag filters, so filtering, if any, is controlled outside the repository by the CircleCI project settings.

The workflow uses the following compatibility matrix:

| Job | PHP image | Database image | Test mode |
| --- | --- | --- | --- |
| `php_8-3` | `cimg/php:8.3` | `mysql:5.7` | Full core tests with line coverage |
| `php_8-4` | `cimg/php:8.4` | `mysql:5.7` | Full core tests |
| `php_8-5` | `cimg/php:8.5` | `mysql:5.7` | Full core tests |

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

Every PHP job installs PHPStan 2.x and runs:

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

The `packages/` path is recursive. In a developer checkout where application submodules and their dependencies are installed, PHPStan can also discover PHP files under nested `node_modules/` or `vendor/` directories. The CI checkout does not initialize those application submodules. When reproducing the check locally, analyze only repository-owned source directories or ensure third-party dependency directories are excluded.

## Tests and package consistency

Before running tests, CI executes:

```bash
php run.php --do=test_package-consistency --level=error --package=core
```

This rejects structural and configuration errors in the `core` package. The test suite is then executed with `--scope=*`, which includes all declared core test scopes.

For more information about these controllers, see [Package utilities](../../operations/deployment-environment/package-utilities.md) and [Code coverage](code-coverage.md).

## Code coverage

Only the PHP 8.3 job collects coverage. This keeps coverage tied to the lowest supported PHP version while the other jobs focus on compatibility.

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

Use a disposable environment with a reachable MySQL instance because the initialization commands recreate framework state. From the repository root, run the validation sequence shown above, then run PHPStan with the repository configuration.

The repository supports the `./equal.run` wrapper for local Unix-like environments. For example:

```bash
./equal.run --do=test_db-connectivity
./equal.run --do=init_db
./equal.run --do=init_package --package=core --import=true
./equal.run --do=test_package-consistency --level=error --package=core
./equal.run --do=test_package --package=core --scope=*
vendor/bin/phpstan analyse --no-progress --level=3 \
  --memory-limit=-1 \
  --configuration=.circleci/phpstan.neon
```

Running the coverage job exactly also requires Xdebug and the compatible `phpunit/php-code-coverage` autoloader expected by `.circleci/coverage.php`. The CircleCI configuration remains the reference for that setup.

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

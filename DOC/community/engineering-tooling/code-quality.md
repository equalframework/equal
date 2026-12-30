# Code quality

Code quality in eQual is primarily about correct, safe, compatible, and maintainable behavior. Review and automated checks protect public contracts, detect regressions, and keep framework and package components consistent.

Use the following order when evaluating a change:

1. **Correctness and compatibility** — the behavior satisfies its contract without introducing regressions.
2. **Tests and coverage** — important successful and rejected scenarios are protected by assertions.
3. **Static analysis** — types, control flow, and suspicious code are checked without executing it.
4. **Package consistency** — eQual schemas, controllers, views, translations, and references agree.
5. **Maintainability** — the implementation is focused, readable, and follows nearby conventions.

No single tool establishes code quality:

| Check | Purpose | Current CI status |
| --- | --- | --- |
| Review and focused tests | Protect behavior, security, and compatibility | Required; core tests run in every job |
| Code coverage | Reveal unexecuted framework lines | Enforced for **lib/equal/** with an 80% threshold |
| PHPStan | Detect type and control-flow problems | Runs at level 3 on PHP 8.4, 8.5, and 8.6, and on PHP 8.3 in the optional coverage job |
| [Fluid Attacks SAST](#security-assessment-with-casa) | Identify potential security weaknesses ahead of a CASA assessment | Run locally on demand |
| **core_test_package-consistency** | Validate eQual package structure and references | Runs for **core** in every job |
| **php -l** | Validate PHP syntax | Required locally for changed PHP files |
| **core_config_format-php** | Apply a small set of mechanical package-formatting rules | Not currently run by CircleCI |

Naming and coding conventions are documented separately in [Coding standards](../contribution-guide/coding-standards.md).

## Correctness and compatibility

The first question for any change is whether it preserves or intentionally changes observable behavior. Review:

- public method and controller contracts;
- response shapes, error keys, exception types, and HTTP statuses;
- access-control and authorization behavior;
- database and lifecycle side effects;
- compatibility with supported PHP versions;
- behavior of existing callers, extensions, and package overrides.

Prefer the smallest change that addresses the requirement. Avoid combining a functional fix with unrelated cleanup because mixed diffs make regressions harder to identify.

When behavior changes intentionally, update the relevant documentation and add a focused test that makes the new contract explicit.

## Tests and coverage

Formatting and static analysis cannot prove runtime behavior. Run the narrowest relevant tests first, followed by the package suite:

~~~bash
./equal.run --do=test_package --package=sale --scope='*'
~~~

Tests should cover successful and rejected scenarios where applicable. Keep assertions close to the test definition and restore persistent fixtures or global settings during rollback.

Coverage helps locate code that the suite did not execute, but a high percentage does not guarantee meaningful assertions or sufficient edge cases. See [Code coverage](code-coverage.md) for the framework coverage policy and local collection procedure.

## Static analysis with PHPStan

PHPStan detects problems that syntax validation cannot, including inconsistent types, undefined variables, invalid property access, and contradictory control flow.

CircleCI runs level 3 analysis using **.circleci/phpstan.neon**:

~~~bash
vendor/bin/phpstan analyse --no-progress --level=3 --memory-limit=-1 --configuration=.circleci/phpstan.neon
~~~

The configuration analyzes **lib/** and **packages/**, bootstraps the framework through **eq.lib.php**, and declares dynamic configuration constants. See [Running PHPStan locally](ci-cd.md#running-phpstan-locally) for installation and commands on Linux, macOS, WSL, and Windows.

Do not change behavior merely to silence a report. Determine whether the message identifies a real defect, incomplete type information, or unsupported dynamic framework behavior, then make the smallest justified correction.

## Security assessment with CASA

The Cloud Application Security Assessment (CASA) is an App Defense Alliance framework based on the OWASP Application Security Verification Standard (ASVS). It defines security controls for web applications and APIs, with the depth of review based on the application's risk and the data it handles. [CASA overview](https://www.appdefensealliance.org/standards/casa).

Fluid Attacks performs static application security testing (SAST). It looks for potential weaknesses in supported source files without running the application. Use the findings to review and fix issues before an assessment. For formal verification, follow the instructions in your CASA notification and work with an authorized assessment lab. [CASA static scanning guidance](https://appdefensealliance.dev/casa/tier-2/ast-guide/static-scan).

### Run the SAST scan with Docker

You need Git and a running Docker engine with Linux container support. Run the following in Bash on Linux, macOS, or WSL with Docker integration enabled. The example scans a fresh eQual checkout without starting eQual or MySQL. For an application assessment, use the application's repository and check out the revision in scope.

~~~bash
mkdir fluidattacks
cd fluidattacks
git clone https://github.com/equalframework/equal.git my_app/

cat > config.yaml <<'EOF'
namespace: my_app
output:
  file_path: /working-dir/Fluid-Attacks-Results.csv
  format: CSV
working_dir: /working-dir/my_app
language: EN
sast:
  include:
    - .
EOF

docker pull fluidattacks/sast:latest
docker run --rm -v "$(pwd):/working-dir" \
  fluidattacks/sast:latest sast scan /working-dir/config.yaml
~~~

Docker mounts the current directory at `/working-dir`, so `Fluid-Attacks-Results.csv` is written beside `config.yaml` on the host. The scan covers supported files present in `my_app/`. If the assessment scope includes submodules, initialize them before scanning. [Fluid Attacks Docker guide](https://docs.fluidattacks.com/find-fix/use-cli/use-scanners/docker) and [scanner configuration reference](https://docs.fluidattacks.com/integrations/scanners/set-up/configure).

Review each finding in the CSV, confirm whether it applies to the scanned code, and rerun the scan after fixing confirmed issues. Keep the report out of Git because it can contain source snippets and details about weaknesses. [Report fields](https://docs.fluidattacks.com/find-fix/use-cli/use-scanners/understanding-outputs).

## Package consistency

Generic PHP tools do not understand relationships between eQual components. Package consistency validates schemas and references across classes, controllers, views, translations, routes, and menus:

~~~bash
./equal.run --do=test_package-consistency --level=error --package=sale
~~~

Run focused consistency controllers during development when one exists, then run the package-wide check before submitting the change.

Changes to `packages/{package}/classes/*.class.php` also require the repository's database preflight and package reinitialization workflow before final consistency and behavioral validation.

## Maintainability

Quality also depends on decisions that automated tools cannot make:

- use established framework and package patterns;
- keep responsibilities and package boundaries clear;
- avoid duplicate logic and unnecessary public APIs;
- keep names, comments, and error keys explicit;
- preserve client-safe errors and send diagnostics only to server-side reporting;
- avoid broad refactoring during a focused fix;
- make the final diff small enough for effective human review.

Nearby code is useful evidence of project conventions, but an existing pattern should not be copied when it conflicts with a documented contract or current repository guidance.

## PHP syntax validation

Run the interpreter's syntax check on every changed PHP file:

~~~bash
php -l packages/sale/actions/booking/bankcheck/add-deposit-number.php
php -l packages/sale/classes/booking/Booking.class.php
~~~

Syntax validation is inexpensive and should run before database initialization or longer test suites.

## Mechanical formatting

Formatting is a final readability and consistency check. It must not drive design decisions or justify behavior changes.

The eQual-specific formatter is the protected action controller **core_config_format-php**. Check mode is the default and does not write files:

~~~bash
./equal.run --do=core_config_format-php --package=sale --path=actions/booking/bankcheck/add-deposit-number.php
~~~

Use **write=true** only when the reported mechanical changes are intended:

~~~bash
./equal.run --do=core_config_format-php --package=sale --path=actions/booking/bankcheck/add-deposit-number.php --write=true
~~~

The formatter accepts a package-relative file or directory and processes directories recursively. It stays inside the selected package, skips symbolic links and dependency directories, validates PHP output, checks idempotence, and replaces changed files atomically.

Its general rules cover leading-comment spacing, `use` ordering, legacy `QN_*` constants, line endings, and final newlines. Specialized transformations currently focus on action handlers and data providers, including announcement metadata, provider declarations, and HTTP response chains.

The formatter can target **classes/**, but it is not a complete entity-class or PSR-12 formatter. It does not decide class architecture, member ordering, fields, hooks, actions, or policies. Those concerns require package conventions and human review.

Use the narrowest path possible and review the resulting Git diff. Do not format an entire legacy package as part of an unrelated change.

The complete mechanical rules are listed in [AGENTS/00-general/PHP-FORMATTING.md](https://github.com/equalframework/equal/blob/master/AGENTS/00-general/PHP-FORMATTING.md).

The root **ecs.php** file is not the package formatter described here and is not invoked by the current CircleCI workflow.

## Recommended validation sequence

For a PHP change:

1. Review the intended behavior, compatibility, security, and side effects.
2. Run focused behavioral tests.
3. Run PHPStan when the change affects analyzed source.
4. Run focused and package-wide consistency checks.
5. Run the package test suite.
6. Run **php -l** on every changed PHP file.
7. Use **core_config_format-php** as a final mechanical check when applicable.
8. Review the final diff for unrelated changes and generated files.

Some inexpensive checks, such as **php -l**, can be executed earlier for faster feedback. This sequence expresses importance, not a restriction on efficient execution order.

## CI enforcement

The current CircleCI workflow enforces PHPStan, core package consistency, the core test suite, PHP-version compatibility, and the framework coverage threshold. It does not currently run **core_config_format-php**.

If formatter checking is added to CI, it should use check mode on an agreed and already formatted scope. CI should report differences and must never rewrite the checkout.

See [CI/CD for the eQual repository](ci-cd.md) for the current jobs and their execution order.

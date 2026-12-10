# Engineering tooling

This section describes the repository-level tools and practices used to develop, validate, and document the eQual framework. It is intended for framework contributors and maintainers. Application deployment and production operations are documented separately under [Operations](../../operations/deployment-environment/server-setup.md).

## Choose a starting point

| Topic | Use it when you need to |
| --- | --- |
| [Development environment](development-environment.md) | Build a local PHP, Apache, optional database, mail-capture, and Xdebug environment with Docker Compose |
| [CI/CD](ci-cd.md) | Understand the CircleCI PHP matrix, validation order, artifacts, and the boundary between CI and deployment |
| [Code quality](code-quality.md) | Select and order behavioral tests, PHPStan, package consistency, syntax checks, formatting, and human review |
| [Code coverage](code-coverage.md) | Reproduce or interpret framework line coverage and its enforced threshold |
| [Dependency tracking](dependency-tracking.md) | Explore the provisional Deptrac layers without treating them as enforced architecture policy |
| [Documentation tooling](documentation-tooling.md) | Write, preview, navigate, validate, and prepare MkDocs documentation |

These pages describe the framework repository as it exists now. Configuration files and executable scripts remain the source of truth when documentation and implementation disagree.

## Typical contribution flow

1. Identify whether the change affects framework internals, a package, documentation, or repository tooling.
2. Read the relevant repository instructions and inspect nearby patterns before editing.
3. Prepare only the services required by the task. Docker and a live database are conveniences for many workflows, not universal requirements.
4. Make the smallest coherent change and add or update focused tests and documentation where behavior changes.
5. Run narrow checks first, followed by the required package, framework, or documentation validation.
6. Review the final diff for unrelated edits, generated output, credentials, and compatibility changes.
7. Let the repository CI matrix confirm supported PHP versions and shared quality gates.

The exact validation depends on the change. A Markdown correction does not require database initialization, while an entity or persistence change usually does. Follow the task-specific repository instructions rather than running every available tool indiscriminately.

## What the repository currently enforces

| Area | Local responsibility | Current CI behavior |
| --- | --- | --- |
| PHP compatibility | Use a supported runtime and syntax-check changed PHP files | Tests PHP 8.3, 8.4, and 8.5 |
| Static analysis | Run PHPStan when the change affects analyzed PHP source | Runs PHPStan level 3 |
| Package consistency | Run focused consistency checks and the impacted package check | Validates the **core** package |
| Behavioral tests | Run the narrowest relevant tests, then the impacted suite | Runs the complete **core** test scope |
| Framework coverage | Add meaningful regression tests for changed framework behavior | Enforces 80% line coverage for **lib/equal/** on PHP 8.3 |
| Dependency boundaries | Use Deptrac only as an exploratory report | Not currently run or enforced |
| Documentation | Preview pages, verify links, and keep both navigation files synchronized | Not currently built by CircleCI |
| Deployment | Follow an explicitly authorized release procedure | No deployment is defined in the repository pipeline |

Passing CI is necessary but does not replace focused local validation. CI currently targets the framework and **core** package; it cannot infer every application package, external service, browser behavior, or documentation rendering issue affected by a change.

## Environment choices

The tracked Docker development bundle provides a reproducible PHP and Apache environment with optional supporting services. Use it when matching the documented runtime or isolating dependencies is useful. A native PHP environment is also valid when it provides the required version and extensions.

A database connection is lazy in eQual. Database-independent controllers and services can run without a live database. ORM persistence, package imports, user-backed authentication, tracked access tokens, and the default core application require one. The [development environment](development-environment.md#is-a-database-required) page explains this boundary and the default MySQL service.

## Sources of truth

| Concern | Primary source |
| --- | --- |
| Local containers and setup | **.docker/dev/** and [Development environment](development-environment.md) |
| CI jobs and compatibility matrix | [`.circleci/config.yml`](https://github.com/equalframework/equal/blob/master/.circleci/config.yml) |
| Coverage collection | [`.circleci/coverage.php`](https://github.com/equalframework/equal/blob/master/.circleci/coverage.php) |
| Static-analysis configuration | [`.circleci/phpstan.neon`](https://github.com/equalframework/equal/blob/master/.circleci/phpstan.neon) |
| Documentation configuration | [mkdocs.yml](../../mkdocs.yml) and [nav.yml](../../nav.yml) |
| Task-specific contributor workflow | **AGENTS/** at the repository root |

When a source-of-truth file changes, update the corresponding page in this section in the same change. Examples include supported PHP versions, database images, coverage thresholds, validation controllers, Docker ports, documentation navigation, and publishing behavior.

## Scope boundaries

Engineering tooling answers how this repository is developed and checked. It does not replace:

- application developer guides for entities, controllers, views, and package behavior;
- operations guides for installing and running production systems;
- contribution rules for commits, pull requests, licensing, and coding standards;
- package-specific documentation and validation;
- an authorized release or deployment procedure.

Start with the page closest to the task, then follow its links to deeper references. This keeps local setup and validation proportional to the change while preserving the repository's shared quality gates.

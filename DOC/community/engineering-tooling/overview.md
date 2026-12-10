# Engineering tooling

This section documents the tools, services, configurations, and practices used to develop, test, analyze, secure, document, maintain, and release the eQual framework.

Intended for framework contributors and maintainers, it provides a common reference for reproducible engineering environments, consistent quality assessment, traceable configurations, and continuity of maintenance.

These tools support the engineering lifecycle of the framework itself.
They are not part of the eQual runtime and are not required to develop or operate applications based on eQual.

Application deployment and production operations are documented separately under [Operations](../../operations/deployment-environment/server-setup.md).

## Topics

| Topic | Description |
| --- | --- |
| [Development environment](development-environment.md) | Local development environments, Docker services, PHP, databases, and debugging |
| [CI/CD](ci-cd.md) | Continuous integration, PHP compatibility matrix, validation pipeline, and artifacts |
| [Code quality](code-quality.md) | Behavioral testing, static analysis, package consistency, syntax checks, formatting, and code review |
| [Code coverage](code-coverage.md) | Framework coverage measurement, interpretation, and thresholds |
| [Dependency tracking](dependency-tracking.md) | Dependency analysis and exploratory architectural validation |
| [Documentation tooling](documentation-tooling.md) | Writing, previewing, validating, and maintaining MkDocs documentation |

## Contribution workflow

Engineering workflows should remain proportional to the nature and scope
of each change.

1. Identify the affected components and review the relevant repository instructions and existing implementation patterns.
2. Prepare the development environment and supporting services required for the task.
3. Implement a focused and coherent change, including regression tests and documentation where applicable.
4. Run targeted checks before broader package or framework validation.
5. Review the final diff for unrelated changes, generated artifacts, credentials, and compatibility issues.
6. Submit the changes for review and continuous integration.

Both native and containerized development environments are supported.
Docker provides a reproducible environment, but neither Docker nor a live database is required for every development task.

Refer to the [Development environment](development-environment.md) and [Code quality](code-quality.md) pages to determine the appropriate setup and validation procedures.

## Quality gates

The following table summarizes local validation responsibilities and the checks currently performed by continuous integration.

| Area | Local validation | Current CI behavior |
| --- | --- | --- |
| PHP compatibility | Use a supported runtime and check changed PHP files | Tests PHP 8.3, 8.4, and 8.5 |
| Static analysis | Run PHPStan on impacted source code | Runs PHPStan level 3 |
| Package consistency | Validate impacted packages | Validates the **core** package |
| Behavioral tests | Run relevant tests and impacted suites | Runs the complete **core** test scope |
| Framework coverage | Provide meaningful regression tests | Enforces 80% line coverage for **lib/equal/** on PHP 8.3 |
| Dependency boundaries | Use Deptrac for exploratory analysis | Not currently enforced |
| Documentation | Preview pages, verify links, and synchronize navigation | Not currently built |
| Deployment | Follow the authorized release procedure | Not part of the current pipeline |

Continuous integration complements rather than replaces local validation.
Its scope is limited to the configured checks and does not cover every application package, external service, browser behavior, or documentation rendering issue.

## Sources of truth

Repository configuration files and executable scripts are the authoritative references for engineering tooling.

| Concern | Primary source |
| --- | --- |
| Development environment | `.docker/dev/` |
| Continuous integration | [`.circleci/config.yml`](https://github.com/equalframework/equal/blob/master/.circleci/config.yml) |
| Coverage collection | [`.circleci/coverage.php`](https://github.com/equalframework/equal/blob/master/.circleci/coverage.php) |
| Static analysis | [`.circleci/phpstan.neon`](https://github.com/equalframework/equal/blob/master/.circleci/phpstan.neon) |
| Documentation | [mkdocs.yml](../../mkdocs.yml) and [nav.yml](../../nav.yml) |
| Contributor instructions | `AGENTS.md` and `AGENTS/` at the repository root |

## Documentation maintenance

Each tool should be documented, where applicable, with its purpose, prerequisites, installation, configuration, usage, and maintenance procedures.

Changes to engineering tools, configurations, dependencies, or validation policies should include corresponding documentation updates.

When discrepancies arise between documentation and implementation, repository configuration files and executable scripts take precedence.
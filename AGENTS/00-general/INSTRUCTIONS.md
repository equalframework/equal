1. Code identifiers, variables, and comments must be written in English.
2. Agents must not merge pull requests.
3. Agents must not modify the `packages/core` package unless the user explicitly asks for that package.
4. Agents must modify as few packages as necessary for package tasks; cross-package changes are allowed only when the requested behavior genuinely requires them. Framework internals tasks must stay inside the identified framework subsystem.
5. Agents must identify every impacted package and explain why it is required before editing package files, or identify the impacted framework subsystem before editing framework files.
6. Agents must not assume that changing a class is sufficient.
7. Agents must always check the impact on `classes/`, `views/`, `i18n/`, `actions/`, and `data/` in every impacted package.
8. Agents must preserve namespace and path consistency.
9. Agents must avoid inventing framework conventions.
10. Agents must prefer existing patterns already present in the package.
11. Agents must keep changes minimal and related to the requested task.
12. Before inventing a CLI command or manually reading many files, agents must look for a framework controller that already exposes the requested information.
13. Use `./equal.run --get=core_config_controllers --package={package}` to discover available controllers for a package, then select the controller whose name and announcement match the requested information.
14. Prefer discovery/configuration controllers such as `core_config_packages`, `core_config_classes`, `core_config_views`, `core_config_controllers`, `core_config_routes`, `core_config_i18n`, and `core_packageinfo` when looking up framework metadata.
15. Inspect a candidate controller contract with `./equal.run --get={controller} --announce=true` or `./equal.run --do={controller} --announce=true`; use the declared `params` to build the final command.
16. For controller files, agents must derive the CLI/PHP controller name from the file path: `packages/{package}/actions/{path}/{name}.php` becomes `{package}_{path_with_underscores}_{name}` and is called with `--do`; `packages/{package}/data/{path}/{name}.php` becomes `{package}_{path_with_underscores}_{name}` and is called with `--get`.
17. When a controller path has no subdirectory, the controller name is only `{package}_{name}`; when it has nested directories, replace each `/` path separator with `_`.
18. Use `./equal.run --do={controller}` for action handlers and `./equal.run --get={controller}` for data providers; pass controller params as CLI flags with the same names declared in `eQual::announce()`.
19. Use `--announce=true` to inspect or validate a controller contract without executing its business logic after `eQual::announce()`.
20. When one controller must call another, use `eQual::run('do', '{controller}', $params)` for action handlers and `eQual::run('get', '{controller}', $params)` for data providers; do not duplicate the target controller logic.
21. When testing a controller that calls another controller, verify both the caller behavior and the target controller contract, using `--announce=true` on the target when only its declared params/response need to be checked.
22. Define reusable model synchronization as a named ORM action and invoke it with `$self->do('action_name')` from hooks.
23. Use model actions, policies, computed fields, or data providers as appropriate.

## Model conventions

- Apply these rules to package model classes; see `AGENTS/reference/orm.md` and `DOC/application-developers/core-development/entities-persistence/entities.md#model-class-conventions`.
- Treat every `packages/{package}/classes/**/*.class.php` file as an ORM model definition. Never create a `Helper` class or place a general-purpose utility class in a package `classes/` directory.
- Keep model-specific PHP logic in the model's own `.class.php` file, including fields, callbacks, policies, ORM actions, and calculations. Do not move model behavior to a companion helper class; controllers, data providers, views, and translations remain in their dedicated directories.
- Keep `get...()` methods defined by `Model` public when overriding them, and reserve the `get` prefix for those public `Model` methods.
- Do not introduce deprecated `cancreate()`, `canread()`, `canupdate()`, `candelete()`, or `canclone()` guards; use operation policies. Policy names such as `can_publish` remain appropriate.
- Give each policy its own `policy*()` method and write every authorization and business check directly in that handler. Do not call or aggregate other policies or delegate checks to private methods. Repeat shared checks where needed. Declare multiple policies on the action or operation. Use generic technical utilities for tasks such as format conversion.
- Define a named ORM action for object behavior. Always invoke entity actions through `->do('action_name')` on the target `Collection`, for example with `$self->do('action_name')` or `self::id($id)->do('action_name')`. Do not call a model's own methods directly with `self::...`. Framework `Model` and `Collection` APIs remain available.
- Override a `do*()` or `policy*()` handler in full. Write any behavior the child still needs directly in its handler and never call the corresponding parent handler. `Model` methods such as `getActions()` and `getPolicies()` can extend inherited declarations.
- Declare the full argument map explicitly at `create()`, `update()`, and other business calls that accept named values. Reserve array unions, merges, filters, and key transformations for cases where the data actually needs to change.
- Use `protected static` for newly declared callbacks and handlers: prefix action handlers with `do`, policy handlers with `policy`, and computed field `function` handlers with `calc`. Public `Model` overrides are exceptions.
- Do not add helper methods to entity classes. Avoid class constants.
- Inject `$orm` into a callback only when indispensable and only through its method signature; prefer `$self`.
- When overriding an inherited field, repeat its complete descriptor. Do not construct a partial override with `array_replace()` or another merge against `Parent::getColumns()`.
- Name policies as boolean predicates whenever possible: `is_...` or `has_...` for states and characteristics, and `can_...` for rights or permitted operations. Keep names business-specific; avoid generic names such as `can_update` or `can_delete`.
- In model callbacks, prefer the injected `$self` collection, which carries the affected identifiers and current language. Request `$orm`, `$auth`, `$dispatch`, `$context` or other injectable services only when needed.
- Keep collections as `Collection` objects (which are Iterator and Countable) during processing, including in callbacks and controllers. Use `foreach` or the collection API directly. Use `toArray()` only when the receiving code requires a PHP array.
- Use the PHP values produced by `DataAdapter::adaptIn()` directly (without casting). Preserve their nullable types and apply explicit conversions at system boundaries when unadapted input needs normalization. See `AGENTS/reference/orm.md` for the effect of ORM projections on relation values.
- For automatic assignments that belong to activation of an instance, prefer `onafterinstantiate()`. Policies authorize operations and must not perform assignments; computed functions must remain side-effect free.
- Every `function` declared by a new entry in an overridden `getActions()` map must name a protected static method implemented in that same class.

## Framework and package boundaries

24. Treat `packages/core/**` as application package code that is off-limits unless explicitly requested.
25. Treat `lib/equal/**`, `public/**`, and framework tests as framework internals; use `AGENTS/70-framework-internals/INSTRUCTIONS.md` for those tasks.
26. If a task appears to require both framework internals and package files, keep the two concerns separate and report both scopes explicitly.
27. Do not use package-specific behavior to justify a framework-level change unless the framework contract is actually wrong.

## Common anti-patterns

28. Avoid converting collections to arrays merely to iterate over them.
29. Do not put write-side workflows in data providers.
30. Do not create an HTTP action handler when an inline ORM action, workflow transition, or existing controller is the correct entry point.
31. Do not call `update()` from computed field logic.
32. Do not duplicate controller or model logic that can be reached through `eQual::run()` or `$self->do()`.
33. Do not silently change error keys, response shapes, HTTP statuses, or public method signatures.
34. Treat every exception message as potentially client-visible because the framework may use it in an HTTP response. Exception messages must contain only the minimum client-safe information and should normally be stable message identifiers in `snake_case`, such as `transaction_already_active`; never include method or class names, paths, queries, configuration values, credentials, or detailed internal state.
35. Send detailed diagnostics to server-side reporting before throwing the client-safe exception. For example, use `trigger_error("SQL::".__METHOD__.' : a transaction is already active.', EQ_REPORT_ERROR);` followed by `throw new \Exception('transaction_already_active', EQ_ERROR_SQL);`. Do not put the diagnostic directly in the exception, such as `throw new \Exception(__METHOD__.' : a transaction is already active.', EQ_ERROR_SQL);`.
36. Never expose raw exception contents in user-facing output, API responses, client-visible logs, or notifications. In particular, do not return or append `$e->getMessage()`, for example `$result['logs'][] = "ERR - {$e->getMessage()}"`, because exception details can disclose security-sensitive information. Diagnostic details may be sent to server-side logs with `trigger_error()` or an equivalent server-only logger; return a generic, stable error key or safe message to the user instead.
37. Do not broaden a task into unrelated cleanup or refactoring.

## Final response format

38. Final responses must distinguish what changed, what validation ran, and what validation was skipped.
39. When reporting commands, use the command actually executed. In PowerShell this usually means `php run.php ...`, not the documentation form `./equal.run ...`.

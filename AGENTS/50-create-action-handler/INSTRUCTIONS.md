1. Identify the correct mechanism before writing anything: `actions/` for an autonomous/mutating application endpoint, `getActions()` for an action carried by a selected entity, and `getWorkflow()` + `core_model_transition` if it is only a status transition.
2. Do not create a file in `actions/` if the need is an action on a collection of objects already selected in a view; in that case, follow the `getActions()` + `doXxx()` method + `core_model_do` button pattern.
3. Inspect similar examples in the same package or on a neighboring entity before choosing the pattern; in this repository, `documents\Document::start_processing`, `documents\processing\DocumentProcess::perform_*`, `purchase\supplier\Suppliership::sync_bank_accounts`, and `hr/actions/employee/Employee/create-user.php` provide the actual conventions.
4. Locate the target business class and check whether it already inherits parent actions; if so, extend using `array_merge(parent::getActions(), [...])` rather than rewriting the entire map. Every `function` declared by a new entry must name a protected static method implemented in that same class.
5. Name the action with an explicit and stable verb, using `snake_case` in `getActions()` and `doPascalCase` for the method; repository names follow patterns like `start_processing`, `perform_matching`, `sync_from_teams`.
6. For model synchronization logic, prefer a named ORM action triggered with `$self->do('action_name')` from hooks instead of a private helper call such as `self::syncSomething($self)`.
7. Declare the inline action in `getActions()` with at least `description`, `policies`, and `function`; `help` may be added if the action is not obvious. Name policies as boolean predicates whenever possible: `is_...` or `has_...` for states and characteristics, and `can_...` for rights or permitted operations. Avoid generic policy names such as `can_update` or `can_delete`.
8. Clearly define the input contract: for `getActions()`, the main input is the current collection (`$self`) and possibly dependencies injected by the framework based on parameter names (`$auth`, `$orm`, `$context`, `$dispatch`, `$lang`, `$values`); for an `action handler`, parameters must be declared in `eQual::announce()`.
9. If the action must accept one or multiple objects via HTTP, follow the repository handler pattern with `id` and optionally `ids`, then normalize the identifier list before processing.
10. For inline ORM actions, move every foreseeable business precondition into declared policies. Before the action function starts, policies must validate the current state, required field values, required relations, compatibility of related objects, and prerequisites for every object in the target collection.
11. Return stable and explicit business error keys, not just free-form messages; examples use keys such as `already_processing`, `missing_due_date`, `invalid_invoice_status`.
12. For inline ORM actions, expected functional blocking belongs exclusively to declared policies. Do not throw or catch domain exceptions in the `do*` method. Standalone controllers under `actions/` may still use stable exceptions for request validation when required by their controller contract; do not transpose that controller convention to inline ORM actions. Reserve `trigger_error("APP::...")` for logging, warnings, and diagnostics.
13. Load fields needed for precondition checks inside the policy with `$self->read([...])`. In the `do*` method, load only fields still required to perform the successful mutations; do not repeat policy checks. Repository actions are designed to work on one or multiple ids, not just a singleton.
14. Do not duplicate logic already present in another action, transition, `onupdate`, or business method; if the behavior already exists, chain with `->do('...')` or call the appropriate existing entry point.
15. Avoid adding public helper methods unless an existing consumer or stable cross-entity API clearly requires them.
16. If the inline action is triggered from a view, the view must use `controller: "core_model_do"` with `params.entity`, `params.action`, and generally `ids: []`; if it is a workflow transition, use `core_model_transition`, not `core_model_do`.
17. Add `visible` only when the action must be exposed in the UI, and `confirm: true` only for genuinely sensitive actions; the repository does not systematically add a view button for every existing action.
18. For an `action handler`, follow the full `eQual::announce()` structure: `description`, `params`, `access` if needed, `response`, `providers`, `constants`, then end with `httpResponse()->status(...)->send()`; handlers in the repository often return `201` or `204`.
19. Derive the action controller name from its file path: `packages/{package}/actions/{path}/{action}.php` maps to `{package}_{path_with_underscores}_{action}` and is called with `./equal.run --do={controller}`.
20. Use `./equal.run --do={controller} --announce=true` to inspect or validate the action contract without executing logic after `eQual::announce()`.
21. When an action handler must call another action handler, use `eQual::run('do', '{controller}', $params)`; when it must fetch data, use `eQual::run('get', '{controller}', $params)`.
22. For an inline action invoked via `core_model_do`, do not build a specific HTTP payload unless necessary; in this repository, such actions mainly mutate business state and rely on standard refresh behavior.
23. Update translations when the action is exposed to the user: at minimum `view -> form.* -> actions -> action.xxx -> label/description`, and include business errors in the `error` block when they must be translatable in the UI.
24. Check business side effects on related objects; in this repository, several actions synchronize or create related objects, so these dependencies must be explicit and consistent.
25. If implementing the action requires editing `getActions()`, `getWorkflow()`, validations, computed fields, or any other `.class.php` method, run `./equal.run --do=test_db-access`; if the configured database does not exist, ensure `config/config.json` exists and is valid, then run `./equal.run --do=init_db`.
26. If any `.class.php` file was modified, reinitialize the impacted package with `./equal.run --do=init_package --package={package} --force=true`.
27. Refer to `AGENTS/AGENTS_REFERENCE.md`, `AGENTS/00-general/VALIDATION-SCHEMAS.md`, and `DOC/application-developers/core-development-guide/controllers-routing/controllers.md` for detailed controller conventions.

## Preflight contract for inline ORM actions

These rules apply to inline ORM actions declared through `getActions()` and implemented by `do*` methods. They do not automatically apply to standalone controllers under `actions/`.

- Design an inline ORM action as a straight-through success path.
- Before the action function is invoked, its declared policies must validate every foreseeable business precondition required for the complete action: the current state, required field values, required relations, compatibility of related objects, and prerequisites for every object in the collection.
- Policies must be side-effect-free. They may read or search for information, but must not create, update, or delete business objects.
- For collection actions, policies must validate the complete target collection before the first mutation occurs.
- Once the policies have passed, the `do*` method must assume that all business prerequisites are satisfied. It must not repeat predictable business checks, intentionally stop for a functional reason, or return a partial business result.
- Expected business failures must be reported by policies using stable error keys. They must not be implemented by throwing or catching exceptions inside the `do*` method.
- Do not use `try/catch` inside an inline ORM action.
- Do not start, commit, roll back, or otherwise manage an SQL transaction inside an inline ORM action, either directly or through an ORM or database helper.
- Unexpected technical exceptions must be allowed to propagate to the framework's normal error handling.
- If an operation can predictably fail only after mutations have started, move the missing prerequisite check into a policy. If this is impossible and the operation requires transactional or compensating behavior, stop and ask for guidance before implementing it as an inline ORM action.

# Validation checklist — General (all tasks)

- [ ] Every modified package was identified, is necessary for the requested behavior, and no package outside that minimal scope was changed; framework-internals changes remain within the identified subsystem.
- [ ] The `packages/core` package was not modified unless explicitly requested.
- [ ] No unrelated files were changed.
- [ ] Naming conventions match nearby package files.
- [ ] Namespaces and paths are consistent.
- [ ] Every added `packages/{package}/classes/**/*.class.php` file defines an ORM model; no `Helper` or general-purpose utility class was added there.
- [ ] Model-specific PHP logic remains in the corresponding model `.class.php` file rather than a companion helper.
- [ ] PHP syntax is valid for all touched PHP files (see validation procedures).
- [ ] JSON syntax is valid for all touched JSON files (see validation procedures).
- [ ] If any `classes/*.class.php` file was modified, `./equal.run --do=test_db-access` was run, or the environment limitation was recorded.
- [ ] If any `classes/*.class.php` file was modified and the configured database was missing, `config/config.json` was confirmed valid and `./equal.run --do=init_db` was run.
- [ ] If any `classes/*.class.php` file was modified, the impacted package was reinitialized with `./equal.run --do=init_package --package={package} --force=true`.
- [ ] Existing package or framework subsystem conventions were followed.
- [ ] No obsolete or duplicate logic was introduced.
- [ ] The change is understandable and reviewable by a human developer.
- [ ] The final response reports changed files, validation commands actually run, and skipped validation with reasons.

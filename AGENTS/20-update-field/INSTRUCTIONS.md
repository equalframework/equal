1. Locate the entity class.
2. Inspect nearby fields for conventions.
3. Add or update the complete field definition. When overriding an inherited field, repeat the full descriptor and do not merge a partial descriptor with `Parent::getColumns()` using `array_replace()` or a similar helper.
4. Check field type, usage, default, required, readonly, relations, and dependents.
5. In field hooks, prefer `$self`, which already carries the affected identifiers and current language, and request injectable services only when needed. When hooks need reusable synchronization logic, expose the behavior as a named ORM action in `getActions()` and trigger it with `$self->do('action_name')` instead of calling a private helper directly.
6. Follow the model conventions in `AGENTS/00-general/INSTRUCTIONS.md` and `AGENTS/reference/orm.md`; computed field handlers are `protected static calc...`, and model helpers and constants should be avoided.
7. If renaming or removing a field, search for all references.
8. Update impacted form views.
9. Update impacted list views.
10. Update filters, routes, actions, exports, dashboards, or data providers when relevant.
11. Update translations in every supported language.
12. Remove obsolete references if a field is renamed or deleted.
13. Avoid changing unrelated fields.
14. If the entity class was modified, run `./equal.run --do=test_db-access`; if the configured database does not exist, ensure `config/config.json` exists and is valid, then run `./equal.run --do=init_db`.
15. If the entity class was modified, reinitialize the impacted package with `./equal.run --do=init_package --package={package} --force=true`.
16. Refer to `AGENTS/AGENTS_REFERENCE.md` for detailed field conventions.

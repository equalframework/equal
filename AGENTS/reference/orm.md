# ORM reference

Use this reference for `classes/*.class.php`, ORM hooks, synchronization logic, computed fields, model actions, and collection semantics.

Key rules:

- Follow the model class conventions in [Entity documentation](../../DOC/application-developers/core-development/entities-persistence/entities.md#model-class-conventions) and `AGENTS/00-general/INSTRUCTIONS.md`; these take precedence over conflicting legacy package examples.
- Every `packages/{package}/classes/**/*.class.php` file defines an ORM model; never create a `Helper` or general-purpose utility class in that tree.
- Keep model-specific fields, callbacks, policies, ORM actions, and calculations in the model's own `.class.php` file rather than a companion helper.
- Prefer existing package model patterns before introducing new abstractions.
- Use `getColumns()` for fields and keep field metadata coherent with nearby entities.
- When overriding an inherited field, repeat its complete descriptor; do not merge a partial descriptor with `Parent::getColumns()`.
- Avoid side effects in computed fields, especially `update()` calls.
- In model callbacks, prefer `$self`, which carries the affected identifiers and current language, and request injectable services only when needed.
- Prefer `onafterinstantiate()` for automatic assignments that belong to activation of an instance.
- Define reusable model synchronization as a named ORM action in `getActions()`. Always invoke entity actions through `->do('action_name')` on the target `Collection`, such as `$self` in a hook.
- Name policies as boolean predicates with `is_...`, `has_...`, or `can_...` whenever possible, while keeping them specific to the business rule.
- Every `function` declared by a new `getActions()` entry must name a protected static method implemented in the same class.
- Do not add helper methods to entity classes. Avoid class constants.
- Preserve policy, error-key, hook, and action behavior when changing existing models.
- After changing `packages/{package}/classes/*.class.php`, check DB access and reinitialize the impacted package as described in `AGENTS.md`.

## Policy handlers

Map each policy name in `getPolicies()` to its own `policy*()` method. Keep all authorization and business conditions visible in that method. Do not call other policies, aggregate their results, or delegate checks to private methods such as `validateAccountingPrerequisites()`. Repeat a shared check in each policy that needs it. Generic technical utilities can handle tasks such as format conversion.

When an action or operation requires several policies, declare each policy by name in its configuration. See [policy handler conventions](../../DOC/application-developers/core-development/entities-persistence/entities.md#policy-handlers).

## Overriding action and policy handlers

An overriding `do*()` or `policy*()` method must implement the complete behavior required by the child class. Write any still-required behavior from the parent explicitly in the override. Never call the corresponding parent handler. This keeps checks and side effects visible, avoids duplicate execution through the parent, and prevents parent edits from implicitly changing the child's behavior.

For `Model` declaration methods such as `getActions()` and `getPolicies()`, a child can call the parent method and extend the returned declarations where the method contract allows it. See [handler overrides](../../DOC/application-developers/core-development/entities-persistence/entities.md#overriding-action-and-policy-handlers).

## Values passed to business methods

Declare the complete associative array of values at the call to `create()`, `update()`, or another business method that accepts named values. Include every value the caller supplies, so readers can see which required fields are provided and which fields an update changes.

Use `+`, `array_merge()`, `array_filter()`, `array_flip()`, or custom key transformations such as `array_flip_keys()` only for a necessary data transformation. When such a transformation is needed, make its purpose and any duplicate-key handling clear. See [explicit call values](../../DOC/application-developers/core-development/entities-persistence/collections/collections-best-practices.md#declare-call-values-explicitly) for an example.

## Relation values after `read()`

Never infer the runtime type of a relational value from `many2one`, `one2many`, or `many2many` alone. Before using it, inspect both:

1. the exact projection passed to `read()`;
2. whether the collection is subsequently converted to a PHP array.

### Without relational subfields

```php
$self->read([
    'identity_id',
    'identities_ids'
]);
```

The loaded values are identifiers:

| Relation | Runtime value |
| --- | --- |
| `many2one` | `int|null` |
| `one2many` or `many2many` | `int[]` |

Use PHP array functions for to-many values:

```php
if(empty($object['identities_ids'])) {
    // ...
}

$removed_ids = array_map(
    fn($id) => -$id,
    $object['identities_ids']
);
```

Do not call `count()`, `ids()`, or `first()` as methods on these values.

### With relational subfields

```php
$self->read([
    'identity_id'   => ['email'],
    'identities_ids' => ['email']
]);
```

The loaded values are ORM objects:

| Relation | Runtime value |
| --- | --- |
| `many2one` | related `Model` or `null` |
| `one2many` or `many2many` | `Collection` of related models |

Use the ORM object and collection APIs:

```php
if($object['identities_ids']->count() > 0) {
    $identity = $object['identities_ids']->first();
}

foreach($object['identities_ids'] as $identity) {
    $email = $identity['email'];
}

$identity_ids = $object['identities_ids']->ids();
```

The same rule applies at every nesting level. Do not pass a `Collection` directly to `empty()`, `reset()`, `array_map()`, or `array_filter()`.

### Mixed and nested projections

A single projection can deliberately produce both collections and arrays of IDs:

```php
$self->read([
    'ownerships_ids' => [
        'communication_preferences_ids' => [
            'is_owner',
            'identity_id'
        ]
    ],
    'owners_ids' => ['identity_id'],
    'identities_ids'
]);
```

In this example:

- `ownerships_ids` is a `Collection`;
- each `communication_preferences_ids` value is a `Collection`;
- `owners_ids` is a `Collection`;
- each projected `identity_id` has no subfields of its own, so it is `int|null`;
- the top-level `identities_ids` has no subfields, so it is `int[]`.

Re-evaluate the rule at each relation in the projection. A parent relation being a `Collection` does not make its scalar child relations models or collections.

### Use adapted field values directly

`DataAdapter::adaptIn()` converts input to the PHP representation selected by the field's usage. The model declares the usage explicitly or derives it from the field type. Use adapted values directly. For example, after `read(['organization_id'])` on an entity where that field is `many2one`, use `$invoice['organization_id']` as `int|null`. Casting to `int` would turn `null` into `0`.

Use explicit conversion when required at a system boundary, such as when reading raw query results, files, third-party library values, or other data that bypasses the adapters. See the [ORM example](../../DOC/application-developers/core-development/entities-persistence/orm.md#use-adapted-field-values-directly).

### Keep collections iterable

Keep `Collection` objects throughout processing, including in callbacks and controllers. Iterate with `foreach` or use the collection API directly.

```php
$collection->read([...]);

foreach($collection as $object) {
    // $object is a Model.
}
```

Do not call `get()` merely to iterate over the result. This needlessly discards the ORM object and collection APIs.

### Explicit array conversion

When a PHP array is actually required, use the explicit `toArray()` method. It recursively converts models and nested collections to lists with numeric indexes:

```php
$objects = $collection->read([...])->toArray();
```

`get()` also performs a recursive conversion but preserves collection IDs as associative keys by default. Avoid it in generated code unless an ID-keyed map is an explicit requirement that cannot be met while retaining the `Collection`:

```php
$objects_by_id = $collection->read([...])->get();
```

After conversion, use PHP array functions rather than `Collection` methods.

### Values passed to relational updates

For a `many2many` update, provide an array of identifiers or relation descriptors, never a `Collection` directly. Signed identifiers can express additions and removals where that update contract is used:

```php
[
    12,   // Add the relation.
    -18   // Remove the relation.
]
```

Practical rule:

```text
Relation without subfields -> ID or array of IDs
Relation with subfields    -> Model or Collection
Call to toArray()          -> recursive conversion to PHP arrays
```

For framework ORM internals under `lib/equal/orm/**`, use `AGENTS/70-framework-internals/INSTRUCTIONS.md`.

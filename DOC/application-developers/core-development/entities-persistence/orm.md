# ORM

eQual comes with an Object-Relational Mapper (ORM) that greatly eases interactions with the database by handling data conversions, class inheritance, and object relations.

The ORM service is dedicated to low-level operations on entities. It handles all tasks related to object search and manipulation, offering an abstract layer for DBMS queries.

Controllers normally manipulate entities through `Collection`, the secured façade that applies capabilities, ACLs, operation policies and data validation where applicable. Deprecated `can...()` guards are still executed for backward compatibility. Direct `ObjectManager` calls are privileged and do not perform user authorization.

!!! important "Logical restriction is not technical immutability"
    Rules declared by an entity govern the secured `Collection` path. They can refuse a user-facing operation without making the underlying record impossible to modify. Trusted code can still perform a direct technical operation through `ObjectManager`, but must provide the authorization and business checks appropriate to its use case. Database constraints and method-specific invariants still apply.

The operation contract matters along two independent axes: whether `Collection` calls the matching operation guard, and whether the operation changes `state` implicitly, explicitly or not at all.

The acronyms **CRUD** (`create`, `read`, `update`, `delete`) and **DWIR** (`draft`, `write`, `instantiate`, `remove`) can be used as informal memory aids for the current method mapping. They are not formal operation families. The authoritative behavior is the contract of each method.

The explicit technical primitives have different lifecycle semantics:

* `draft()` creates an incomplete persistent object without data validation and invokes `oncreate()` followed by `onaftercreate()`;
* `write()` persists fields without data validation, callbacks or an implicit state transition;
* `instantiate()` validates the draft's required fields and uniqueness, changes its state to `instance`, and then invokes `onafterinstantiate()`;
* `remove()` permanently deletes records without the legacy `canDelete()` guard or deletion callbacks.

Creation and instantiation are separate events that can occur in the same operation. `create()`, `create(['state' => 'draft'])` and `draft()` invoke the creation hooks. When `create()` produces an `instance`, it additionally invokes `onafterinstantiate()` after `oncreate()` and `onaftercreate()`. A draft reaches the instance lifecycle later through `update()` or `instantiate()`.

Draft creation always uses field `oncreate` callbacks and never field `onupdate` callbacks. `ORM_EVENTS_FORCE_ONUPDATE_AT_CREATION` only applies when creation targets the `instance` state.

Because `update()` targets `instance` when `state` is omitted, an update issued from `oncreate()` or `onaftercreate()` can unintentionally instantiate a draft. Prefer `write()` for a callback-side technical write that must preserve state. When update validation and callbacks are required, read the current state and include it explicitly in the values passed to `update()`.

The `Collection` methods `create()`, `read()`, `update()`, `write()` and `delete()` still call the deprecated `can...()` compatibility guards. `draft()` and `instantiate()` do not. New rules must be declared through `getOperationPolicies()`. Calling methods directly on `ObjectManager` bypasses the secured façade entirely, and `remove()` is only exposed at that low level.

## What `write()` Actually Does

`write()` is a narrow technical persistence primitive. Use it when the caller has intentionally decided that the normal update callbacks and automatic lifecycle effects must not run. It is not a faster synonym for `update()` and it is not a workflow operation.

Both variants write the same values to every selected object, preserve the current `state`, and update the audit fields `modifier` and `modified`. Their security boundary is different:

| Concern | `Collection::write()` | `ObjectManager::write()` |
| -------------------------- | --------------------- | ------------------------ |
| UPDATE capability          | Checked, including allowed-field restrictions | Not checked |
| ACL                        | Checked for the selected objects and fields | Not checked |
| UPDATE operation policies  | Checked               | Not checked |
| Legacy `canupdate()`       | Checked for backward compatibility | Not called |
| Operation log              | One `write` entry per object | None |
| Failure contract           | Throws an exception for a rejected or failed write | Returns updated existing IDs, `[]` if none exist, or a negative error code |

### Lifecycle and callbacks

Neither variant performs an implicit lifecycle transition. The `state` field is discarded, so a draft stays a draft, an instance stays an instance, and another technical state is preserved.

No update or instantiation callback sequence is executed:

* no `onbeforeupdate()`, `onupdate()` or `onafterupdate()` entity callback;
* no `onbeforeinstantiate()`, `oninstantiate()` or `onafterinstantiate()` entity callback;
* no field `onupdate` or `onrevert` callback;
* no dependent computed-field invalidation or instant-field recomputation;
* no automatic workflow-transition lookup or execution.

Creation callbacks are not relevant because `write()` only targets existing identifiers. If a status field is written directly, its raw value is stored without executing the named workflow transition, its domain or policies, or its `onbefore`/`onafter` handlers. Use `Collection::transition()` or a named action for a business transition.

The absence of lifecycle callbacks does not mean that storage is free of all side effects. Field-type storage still runs. For example, writing a `one2many` field changes the inverse links and can invoke its `ondetach` handler; writing a `many2many` field changes the relation table; binary and multilang fields use their normal storage mechanisms.

### Validation, fields, and database effects

`write()` does not validate types, usages, entity constraints, required fields or unique keys. It also does not enforce the model's `readonly` metadata. Values are still adapted to storage types, and database constraints can still reject them.

Unknown fields and the protected fields `id`, `creator`, `created`, and `state` are silently discarded. `ObjectManager::write()` also discards `model`. Supplied `modifier` and `modified` values do not win: the persistence layer replaces them with the authenticated user (or root fallback) and current time. Other fields, including stored computed fields, relation fields and `deleted`, are technically writable when present in the schema.

This makes `write()` unsuitable for ordinary business updates that require the omitted validation or lifecycle effects. It is appropriate for a controlled technical correction, a callback-side write that must preserve a draft, or trusted maintenance code that already established its invariants.

### Result and refresh behavior

`Collection::write()` returns the same collection for chaining. An empty collection, an empty value map, or a map containing no writable known field is a no-op. The collection is not re-read after persistence, so generated audit values, normalized relation values, database-side changes and unrelated computed values should be considered unloaded or potentially stale until an explicit `read()`.

A direct `ObjectManager::write()` filters out non-existing identifiers and returns only the existing IDs it targeted. Unlike the collection façade, a direct call with an empty or fully discarded field map still touches `modifier` and `modified` on those records.

Use the following decision rule:

| Intent | Method |
| --- | --- |
| Normal business update with validation, operation policies, callbacks, computed dependencies and automatic transitions | `Collection::update()` |
| Technical write that must preserve state, while retaining UPDATE capability, ACL and operation-policy checks | `Collection::write()` |
| Privileged technical write after the caller has performed every required authorization and business check | `ObjectManager::write()` |
| Explicit draft-to-instance lifecycle | `Collection::instantiate()` or `Collection::update()` with the intended state contract |
| Named business status change | `Collection::transition()` or a named action |

See [Lifecycle Contract by Operation](entities.md#lifecycle-contract-by-operation) for the operation-by-operation comparison, including automatic and explicit state changes.

For the broader lifecycle model—entity contract, secured façade and privileged persistence—see [Entity Lifecycle and Technical Persistence](entities.md#entity-lifecycle-and-technical-persistence).

However, direct use of the ORM in controllers (or entity event handlers) is permitted (as is the use of the DBManipulator service), but it should be done with caution as it poses a potential security risk. Additionally, controllers that inject the ORM service generate a warning during package integrity checks.

Furthermore, no operation log is emitted at this level and the ORM does not authorize operations from the current user. Some persistence methods still read the authenticated user to populate audit fields such as `creator` or `modifier`, with the root user as fallback.

The ORM implements methods allowing to:

- run `create`, `read`, `update` and `delete` operations;
- run the explicit technical lifecycle operations `draft`, `write`, `instantiate` and `remove`;
- retrieve a list of IDs matching search criteria.

---

## Object Definition

### Models

In the ORM system, object definitions are structured using classes that inherit from `equal\orm\Model`. This base class provides methods and properties that are common to all objects within the system.

Inside a package, every file matching `packages/{package}/classes/**/*.class.php` is an ORM model definition. The `classes/` tree is not a location for service, utility, or `Helper` classes. Logic that belongs to a model should be declared in that model's own `.class.php` file; use the dedicated controller, data-provider, view, or translation directories only for their respective artifacts.

#### Fields Definition

Each model class must implement at least one mandatory method: `getColumns()`. This method is essential as it defines the model fields.

The `getColumns()` method returns an associative array mapping field names to their definitions. This method allows for the specification of each field's characteristics, such as type, default values, constraints, and any other relevant attributes.

Below is a basic implementation of the `getColumns()` method:

```php
<?php
[...]

public static function getColumns() {
    // Returns an empty array by default
    return [];
}
```

#### Use adapted field values directly

When the ORM loads scalar field values, `DataAdapter::adaptIn()` converts them to the PHP representation selected by the field's usage. The model declares a usage explicitly or derives it from the field type. Use correctly adapted values directly so the declared type and any `null` value are preserved.

For an invoice whose `organization_id` is a `many2one` field, reading it without relational subfields yields `int|null`.

```php
$self->read([
    'id',
    'organization_id'
]);

foreach($self as $id => $invoice) {
    $organization_id = $invoice['organization_id'];

    // ...
}
```

Adding `(int)` to the assignment is redundant for an integer and would turn an absent relation (`null`) into `0`. If the operation requires an organization, check that the relation is present.

Use an explicit conversion at system boundaries when the source does not guarantee the required type. This includes unadapted external data, raw query results, files, values from third-party libraries, and processing that bypasses the adapters.

#### Overriding an Inherited Field

When a child model overrides an inherited field, its descriptor replaces the parent descriptor as a whole. The child must therefore repeat the complete field definition, including every property that must remain effective.

Do not build a partial override from the parent descriptor:

```php
'operation_assignment' => array_replace(
    ParentModel::getColumns()['operation_assignment'],
    ['dependents' => ['is_reconcilable']]
)
```

Instead, declare the complete descriptor in the child model. This keeps the resulting schema explicit and prevents an ancestor change from silently altering the child field.

---

## Default Values

The `default` property of a field allows automatically assigning a default value when creating a new object. The framework supports scalar values, closures, and references to class methods for defining default values.

### Scalar Values

Scalar values include numbers, strings, and results from PHP function calls that are evaluated when the class is parsed. In this case, there is no special handling, and all created instances will have the value (or the result of the function) as assigned during the class declaration. This assignment of default values occurs when the ORM first retrieves the class definition.

For example:

```php
<?php 
[...]
    
'day' => [
    'type'    => 'date',
    'default' => time()
]
```

This will generate instances with the same timestamp for all subsequent calls within the same thread.

### Closures

Using a closure allows for dynamic generation of default values, where a new value can be determined each time a new instance is created. However, this method is limited to basic functionalities and does not allow for the retrieval of contextual information (like services, current user, etc.).

Example of using a closure:

```php
<?php 
[...]
    
'day' => [
    'type'    => 'date',
    'default' => function () { return time(); }
]
```

This configuration will generate instances with a different timestamp for each creation of a new instance.

### Class Methods

Default values can also be defined by referencing a class method. This method can dynamically compute the default value based on additional context such as the current user.

For instance:

```php
<?php 
[...]
    
'user_id' => [
    'type'           => 'many2one',
    'foreign_object' => 'core\User',
    'default'        => 'defaultUserId'
]

public static function defaultUserId($self, $auth) {
    return $auth->userId();
}
```

In this example, the default value for the `user_id` field is dynamically obtained from the `defaultUserId` method, which utilizes the current authentication service to fetch the user ID.

### Settings

Default values for fields can be dynamically defined using a Setting value. This mechanism allows eQual to retrieve default values directly from the settings stored in the database. To enable this functionality, configure the field's `default` value as `defaultFromSetting`.

If the corresponding Setting is not found in the database, the `setting_default` value will act as a fallback.

Example of using a setting:

```php
<?php
[...]

'printer_type' => [
    'type'            => 'string',
    'selection'       => [
        'pos-80',
        'iso-a4'
    ],
    'description'     => 'Printer format to be used for Point Of Sale tickets.',
    'default'         => 'defaultFromSetting',
    'setting_default' => 'iso-a4'
]
```

For eQual to find the Setting, it must be part of the *default* `SettingSection` and follow a naming convention for the `Setting` code field.

| Field   | Value                      |
| ------- | -------------------------- |
| package | identity                   |
| section | default                    |
| code    | center_office.printer_type |

The code is composed of:

- The namespace (without the package) in snake case and dotted instead of slashed (e.g., `core\alert\MessageModel` becomes `alert.message_model`)
- The field name prefixed by a dot

In that case, if the Setting `identity.default.center_office.printer_type` does not exist, `iso-a4` will be used as default.

This approach provides greater flexibility in assigning default values to fields, allowing adjustments to be made dynamically via database settings without requiring code changes. This eliminates the need for redeployment or manual code modifications when default values need to be updated, streamlining maintenance and enhancing adaptability.

---

## Classes Inheritance

Classes can extend other classes, potentially from different packages, to add new fields or customize behavior.

When a class inherits from another, objects instantiated from this class will contain not only the fields defined in the class itself but also all the fields defined in its ancestor classes. There can be multiple levels of inheritance.

All model classes inherit from the class `equal\orm\Model`.

### Object Storage

To store objects, the ORM utilizes a dedicated table in the database following the active record pattern. By convention, the name of the table is derived from the class that starts the current storage branch, with the full namespace converted to snake case. A storage branch starts at a class that inherits directly from `equal\orm\Model`, at the first concrete model below an abstract class, or at a model that explicitly defines its own table. For example, objects of the class `realestate\RentalUnit` are stored in the `realestate_rentalunit` table.

However, it is also possible to have inheritance that is distinct from the table assignment in the database.

When concrete descendants share inherited behavior but must remain distinct persistence models, each class can explicitly define its table through the `getModelTable()` method.

### Model Storage and Discrimination

Several model APIs participate in inheritance, but each has a specific responsibility:

| API | Responsibility |
| --- | --- |
| `getFlags()` | Effective cross-cutting characteristics such as system, private and audited behavior. |
| `isAbstract()` | Whether the PHP class can be instantiated directly. |
| `getSlug()` | Conventional conversion of a fully qualified class name to a SQL identifier. |
| `getModelTable()` | Physical table containing the records manipulated through the model. |
| `getModelScope()` | Optional logical restriction on the system `model` column. |

Do not derive a model scope by comparing `getModelTable()` with `getSlug()`. A table name says where records are stored; a model scope says which records in that table belong to the logical model.

#### Conventional SQL names

`getSlug()` lowercases a fully qualified class name and replaces namespace separators with underscores:

```text
core\auth\AuthenticationFactor
    -> core_auth_authenticationfactor
```

It is a naming utility only. It may be used by `getModelTable()`, but it never decides whether the ORM adds a `model` filter.

#### Physical storage with `getModelTable()`

Concrete models normally share the table of the first concrete class in their inheritance branch. For example:

```text
Model
└── A              -> table A
    └── B          -> table A
        └── C      -> table A
```

The default resolver also creates a storage boundary below an abstract parent. Each first concrete descendant starts its own branch table:

```text
Model
└── AbstractBase (abstract)
    ├── B          -> table B, getModelScope() -> null
    │   └── C      -> table B, getModelScope() -> C::class
    └── D          -> table D, getModelScope() -> null
```

`B` and `D` each operate on their full table because their table differs from the one resolved for their abstract parent. Their descendants share the same table and are therefore scoped to their exact persistent model by default.

A model can create an explicit storage boundary by overriding `getModelTable()`:

```php
class B extends A {
    public static function getModelTable(): string {
        // Bind this inherited implementation to the class where it is declared.
        return static::getSlug(self::class);
    }
}
```

If `C` extends `B` and inherits this method, both `B` and `C` use B's table. Since B's table differs from A's table, B is the unrestricted root of that storage branch, while C is scoped to its own records:

```text
Model
└── A              -> table A, getModelScope() -> null
    └── B          -> table B, getModelScope() -> null
        └── C      -> table B, getModelScope() -> C::class
```

A later descendant can override `getModelTable()` again to start another storage branch. An override may also return an arbitrary explicit table name:

```php
public static function getModelTable(): string {
    return 'custom_table_name';
}
```

`getTable()` remains available as a deprecated instance-level compatibility accessor. New storage boundaries must override the static `getModelTable()` method so that `getModelScope()` can compare the model table with its parent's table.

#### The system `model` column

Every ORM schema includes a readonly `model` field containing the fully qualified persistent model name. The ORM supplies its default value; a standard update cannot use it as an ordinary mutable business field.

`getModelScope()` determines whether operations performed through a class are restricted to a specific value in that column:

```text
null        -> no model discriminator restriction; operate on the full table
class name  -> operate only on rows whose model value exactly matches that class
```

The default implementation gives every storage root access to its full table. A class is a storage root when it inherits directly from `Model` or when its resolved table differs from its parent's table. A class that shares its parent's table is scoped to its exact class:

```text
Model
└── A              getModelScope() -> null
    └── B          getModelScope() -> B::class
        └── C      getModelScope() -> C::class
```

Consequently, `B::search()` does not automatically include rows belonging to `C`.

The two additional storage-root cases follow the same rule:

```text
Model
├── AbstractBase (abstract)
│   └── ConcreteRoot       -> own table, getModelScope() -> null
│       └── ConcreteChild  -> same table, getModelScope() -> ConcreteChild::class
└── SharedRoot               -> own table, getModelScope() -> null
    └── ExplicitStorageRoot       -> overridden table, getModelScope() -> null
        └── StorageChild          -> same table, getModelScope() -> StorageChild::class
```

The default scope is therefore derived from the storage boundary. A model can still override `getModelScope()` when it must reuse another model's discriminator or explicitly operate on the full table:

```php
public static function getModelScope(): ?string {
    return null;
}
```

#### Behavioral extensions

A PHP subclass can extend behavior without introducing a new persistent subtype. Such a class must explicitly reuse the scope of the model it represents:

```php
class BExtension extends B {
    public static function getModelScope(): ?string {
        return B::getModelScope();
    }
}
```

Both classes then operate on rows whose discriminator is B's scope. Name the represented model explicitly; `parent::getModelScope()` would preserve the late-static called class and can therefore resolve to the extension instead.

The same pattern can extend an unrestricted root:

```php
class AExtension extends A {
    public static function getModelScope(): ?string {
        return A::getModelScope();
    }
}
```

Because A's scope is `null`, the extension keeps access to the full table. A later subclass can become a distinct persistent subtype again:

```php
class SpecializedB extends BExtension {
    public static function getModelScope(): ?string {
        return static::class;
    }
}
```

#### Inheritance patterns at a glance

The following summary compares the storage and default scope rules for the main inheritance patterns:

| Pattern | Inheritance | Storage | Effective scope | Implementation |
| --- | --- | --- | --- | --- |
| **Shared persistent inheritance** | `A > B > C` | A single table, `A` | `A: null` · `B: B::class` · `C: C::class` | Use ordinary concrete inheritance; do not override `getModelTable()` or `getModelScope()`. |
| **New storage branch** | `A > B > C` | `A` in table `A`; `B` and `C` in table `B` | `A: null` · `B: null` · `C: C::class` | Override `getModelTable()` in `B`; the default scope resolver then returns `null` for `B` automatically. |
| **Inheritance through an abstract class** | `A abstract > B > C` | `B` and `C` in table `B` | `B: null` · `C: C::class` | Declare `A` as an abstract PHP class; no table or scope override is required in `B` or `C`. |
| **Behavioral extension** | `A > B > C` | The same storage as the represented model | `C: B::class` | Override `getModelScope()` in `C` and explicitly return the represented model's scope. |

The corresponding minimal declarations are shown below. Method bodies unrelated to storage and discrimination are omitted.

**1. Shared storage**

Shared persistent inheritance uses the default behavior throughout the hierarchy:

```text
A               -> table A, scope null
└── B           -> table A, scope B::class
    └── C       -> table A, scope C::class
```

```php
class A extends Model {
}

class B extends A {
}

class C extends B {
}
```

No storage or scope method is overridden. `A` owns the table, while the default discriminator scope makes `B` and `C` distinct persistent subtypes.

**2. New storage branch**

A new storage branch is created by overriding `getModelTable()` in the class that starts the branch:

```text
A               -> table A, scope null
└── B           -> table B, scope null
    └── C       -> table B, scope C::class
```

```php
class A extends Model {
}

class B extends A {
    public static function getModelTable(): string {
        return static::getSlug(self::class);
    }
}

class C extends B {
}
```

`B` and `C` both use B's table. No `getModelScope()` override is needed in `B`: because its table differs from A's table, the default implementation already returns `null`. Overriding only `getModelScope()` to return `null` would not create a storage branch; `B` would still use A's table and would operate on that table without a discriminator restriction.

The same table override can be provided by the `HasOwnTable` trait:

```php
use equal\orm\traits\HasOwnTable;

class B extends A {
    use HasOwnTable;
}
```

**3. Abstract base**

Inheritance through an abstract class relies on the PHP `abstract` keyword and the default table resolver:

```text
A (abstract)
└── B           -> table B, scope null
    └── C       -> table B, scope C::class
```

```php
abstract class A extends Model {
}

class B extends A {
}

class C extends B {
}
```

No storage or scope method is overridden. As the first concrete descendant of `A`, `B` starts its own table and receives a default scope of `null`; `C` inherits B's table and is scoped to `C::class`.

**4. Behavioral extension**

A behavioral extension keeps the represented model's table and explicitly reuses its scope:

```text
A               -> table A, scope null
└── B           -> table A, scope B::class
    └── C       -> table A, explicitly reuses B's scope (B::class)
```

```php
class A extends Model {
}

class B extends A {
}

class C extends B {
    public static function getModelScope(): ?string {
        return B::getModelScope();
    }
}
```

`C` therefore operates on B's persistent records instead of introducing records discriminated as `C`. Name `B` explicitly: `parent::getModelScope()` would preserve `C` as the late-static called class and would resolve to `C::class`. If a behavioral extension represents an unrestricted storage root instead, return that root's scope explicitly; for example, `A::getModelScope()` returns `null`.




#### Abstract models and record creation

PHP's native `abstract` keyword is the source of truth for instantiability. Use the final `$class::isAbstract()` model API when code must check it; abstractness is not represented by an entity flag.

For a concrete class, the ORM derives the default persistent discriminator from its model scope:

```php
$scope = $class::getModelScope();
$values['model'] = $scope ?? $class;
```

This produces the following behavior:

| Class kind | Scope | Stored `model` value |
| --- | --- | --- |
| Root model below `Model` | `null` | Concrete class name |
| First concrete model below an abstract class | `null` | Concrete class name |
| Model defining a distinct table | `null` | Concrete class name |
| Descendant sharing its parent's table | Exact descendant class | Exact descendant class |
| Behavioral extension of `B` | `B::class` | `B::class` |
| Unrestricted extension of a root | `null` | The concrete extension class |

A `null` scope means that reads and mutations are not restricted by a discriminator. It does not mean that the SQL `model` value is `NULL`.

Model discrimination is enforced by the ORM across direct `ObjectManager` calls and typed `Collection` operations. Search adds the structural discriminator to every `OR` branch, so a caller-provided domain cannot widen the model scope. Identifier validation likewise rejects IDs belonging to another subtype before reads, writes, updates or deletions proceed. See [Searching](../data-rules-processing/searching.md#structural-model-scope) for the search behavior.

### Management of Relationships

The ORM automatically manages relationships between entities, with dynamic support for overrides, avoiding the need to manually redefine relational fields.

#### Dynamic Entity Creation

When eQual encounters a request for an entity that does not yet exist, but whose namespace corresponds to a parent entity, the framework dynamically generates an empty entity that extends this parent entity. This ensures that relationships between entities remain consistent, even without explicitly overriding the fields. The framework follows a standard naming convention by automatically subclassifying entities under the schema `my\package\name\space\Class`.

##### Direct Relationships

In a direct relationship between two entities:

```php
A {
  b: rel_B
}

B {
  a: rel_A
}

my\A extends A {
  
}

my\B extends B {
  
}
```

When an entity `my\A` requests the property `b`, the framework automatically returns an object of class `my\B`.

##### Indirect Relationships

In the case of indirect relationships, where an intermediate entity links two other entities:

```php
A {
  c: rel_C
}

B {
}

C {
  b: rel_B
}

my\B extends B {
  other: any
}

my\C extends C {
}

my\A extends A {
}
```

When the relationship `c.b` is requested from the entity `my\A`, the ORM will return an object of class `my\B`, allowing access to the additional field `other` defined in class `my\B`.

#### Namespace Handling in Relationships

When processing relational fields, the ORM automatically checks the namespace of the related entities. If part of the namespace does not directly match the package of the processed entity but refers to an existing package, the framework prefixes the current processing package to the namespace. This ensures that custom entities are used when necessary.

#### Resolution of Parent Entities

If a custom entity does not exist in a given namespace, the ORM falls back to the parent entity. This ensures the consistency of the relational schema and prevents inconsistencies when extended entities are involved.

#### Advantages

- **Transparent entity overriding**: It is not necessary to manually override entities to maintain relationship consistency
- **Relational consistency**: Dynamically generated entities retain correct relationships with their parent entities, ensuring access to all properties and methods, even in complex relationships
- **Simplicity in view overriding**: Views can be overridden without requiring entity rewriting, facilitating changes in user interfaces and data relationships

#### Constraints

- **Naming conventions**: Entity overrides must follow the framework's naming convention, such as `package\name\space\Class` and `my\package\name\space\Class`
- **Namespace collisions**: There can be no namespace collisions; if the second part of a class's namespace matches a package name, then this class **must** be inherited from a parent class within that package

### Impact on Translations

Inheritance affects translation files as well. All fields are eligible for providing a translation. If some fields are common between a class and its ancestor, they can be overridden. If not, the translations from the first ancestor declaring a translation will be utilized.

If a JSON file is absent for a given class, the system returns the first available JSON file from the class ancestors. For example, if no translation file is defined for `lodging\realestate\RentalUnit`, then the translation file for `realestate\RentalUnit` will be returned.

### Impact on Views

The inheritance system influences how views are managed. When a view is related to a class that inherits from another, the view can leverage all the properties and methods available from the ancestor classes. This allows for a more flexible and powerful user interface design, accommodating extended functionality as defined by the inheritance chain.

---

## Value Generation for Seeding

When seeding is executed, each entity field can receive a value based on different strategies. For more details on model generation, see the model generation controller in generate.php.

### General Logic

1. **Generation Function**: If the entity has a specific method to generate the field's value, it is used:
   ```php
   if ($field_has_generate_function && method_exists($params['entity'], $field_descriptor['generation'])) {
       $new_entity[$field] = $params['entity']::{$field_descriptor['generation']}();
   }
   ```

2. **Random Value**:

      * If the field is **not required**, there is a **5% chance** it will be left empty (`null`)

      * Otherwise, the value is dynamically generated based on the **field type**

### Generation Based on Field Type

#### Based on Usage

If the field has a specific usage (e.g., `email`, `phone`, `name`), the `UsageFactory` is used to generate an appropriate value:

```php
if (isset($field_descriptor['usage'])) {
    try {
        $usage = UsageFactory::create($field_descriptor['usage']);
        return $usage->generateRandomValue();
    } catch (\Exception $e) {
        // Usage issue
    }
}
```

#### Based on Field Name

Some well-known fields are associated with specific methods:

| Field Name        | Associated Method        |
| ----------------- | ------------------------ |
| `username`        | `self::username()`       |
| `firstname`       | `self::firstname($lang)` |
| `lastname`        | `self::lastname($lang)`  |
| `fullname`        | `self::fullname($lang)`  |
| `legal_name`      | `self::legalName($lang)` |
| `address_street`  | `self::addressStreet()`  |
| `address_zip`     | `self::addressZip()`     |
| `address_city`    | `self::addressCity()`    |
| `address_country` | `self::addressCountry()` |

#### Based on Field Type

If the field does not match a specific case, a random value is generated based on its type:

| Field Type | Associated Method                | Description                                       |
| ---------- | -------------------------------- | ------------------------------------------------- |
| `string`   | `self::plainText()`              | Generates random text                             |
| `boolean`  | `self::boolean()`                | Randomly returns `true` or `false`                |
| `integer`  | `self::integerByLength(9)`       | Generates a random integer (9 digits)             |
| `float`    | `self::realNumberByLength(9, 2)` | Generates a floating-point number with 2 decimals |

---

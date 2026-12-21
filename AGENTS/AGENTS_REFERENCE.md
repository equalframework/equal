## 📘 Overview

This guide is intended for LLM agents assisting developers working on software projects based on the eQual framework. It describes what the agents are allowed to do, how code should be modified or added, and the standards and conventions to follow to ensure safe, clean, and maintainable contributions.

------

## 📌 Agent Role and Responsibilities

- Agents act as assistants to human developers: they can propose and generate full code implementations, but human review is always required.
- Agents may create pull requests, but must not merge them.
- The goal is to accelerate development by performing repetitive or well-structured changes.

------

## 📦 Scope of Intervention

### Package boundaries

- Agents must modify as few packages as necessary. Cross-package changes are allowed when the requested behavior genuinely requires them, and every impacted package must be identified explicitly.
- The `core` package is off-limits, even if present.

### Allowed Components (within the impacted packages)

| Component         | Folder path    | File extension | Notes                            |
| ----------------- | -------------- | -------------- | -------------------------------- |
| Class definitions | `classes/`     | `.class.php`   | ORM entities inheriting `Model`  |
| Action handlers   | `actions/`     | `.php`         | Controller-like endpoints        |
| Data providers    | `data/`        | `.php`         | Structured data access functions |
| Views             | `views/`       | `.json`        | UI layout definitions            |
| Translations      | `i18n/{lang}/` | `.json`        | Per-entity translation files     |

Each of these folders is organized by entity namespace. For example:

- `classes/booking/Booking.class.php` → entity `sale\booking\Booking`
- `data/booking/Booking/**/*.php` → data providers for that entity
- `actions/booking/Booking/**/*.php` → action controllers
- `views/booking/Booking.*.json` → views for that entity
- `i18n/fr/booking/Booking.json` → translations for that entity in French

------

## 🧱 Entity Class Structure (ORM Model)

Each class:

- Inherits from `equal\orm\Model`
- Is located at `classes/{namespace}/Entity.class.php`
- Defines fields via `getColumns()`

Every `.class.php` file under a package `classes/` directory is an ORM model. Never create a `Helper` or general-purpose utility class there. Keep logic that belongs to a model in that model's own file; separate controllers, data providers, views, and translations continue to use their dedicated directories.

### Field Types

| Type      | Description                   |
| --------- | ----------------------------- |
| string    | Plain or formatted text       |
| integer   | Whole number                  |
| float     | Decimal number                |
| boolean   | True/false                    |
| date      | Date only                     |
| datetime  | Date and time                 |
| many2one  | Foreign key                   |
| one2many  | Reverse foreign key           |
| many2many | Many-to-many via join table   |
| computed  | Dynamically calculated field  |
| alias     | Field alias for another field |

### Field Properties

| Property                                            | Purpose                                             |
| --------------------------------------------------- | --------------------------------------------------- |
| `type`                                              | Mandatory, specifies field type                     |
| `usage`                                             | Refines format/rendering (e.g. `amount/money:2`)    |
| `default`                                           | Default value (static, method, closure, or setting) |
| `required`                                          | Enforces presence                                   |
| `readonly`                                          | Prevents user editing                               |
| `selection`                                         | Restricts possible values                           |
| `multilang`                                         | Enables i18n support                                |
| `onupdate`                                          | Method called on field change                       |
| `onrevert`                                          | Method called when value is cleared                 |
| `foreign_object`, `foreign_field`, `rel_table` etc. | Define relations                                    |
| `domain`                                            | Filters valid values for relation                   |
| `dependents`                                        | Triggers refresh of related computed fields         |

When overriding an inherited field, repeat the complete descriptor in the child class. Do not construct a partial override by merging `Parent::getColumns()['field']` with a small patch: the child definition must remain explicit and independent from later parent changes.

------

## 🧮 Computed Fields

| Property      | Description                                       |
| ------------- | ------------------------------------------------- |
| `type`        | Must be `computed`                                |
| `function`    | Method name or closure computing the value        |
| `result_type` | Output type (same list as normal field types)     |
| `store`       | If true, value is persisted to DB                 |
| `relation`    | Path to fetch related values via relations        |
| `instant`     | Force instant recomputing of the field when reset |

Avoid calling `update()` inside a computed field function.

### Runtime Shape of Relations Loaded by `read()`

The relation type alone does not determine the runtime value. The projection passed to `read()` and any subsequent array conversion do:

- without subfields, `many2one` yields `int|null`, while `one2many` and `many2many` yield `int[]`;
- with subfields, `many2one` yields a related `Model|null`, while `one2many` and `many2many` yield a `Collection`;
- `toArray()` recursively converts models and nested collections to PHP arrays.

Keep a `Collection` as a collection and iterate over it by default; do not call `get()` merely to iterate. When a PHP array is actually required, prefer the explicit `toArray()` method. Use PHP array functions only for array values and the ORM collection API only for `Collection` values. Never pass a `Collection` directly to a relational `update()`. Before generating or reviewing code that consumes a relation, read the complete rules and examples in `AGENTS/reference/orm.md`.

------

## 🚀 Inline Actions on Entities

For all package model method visibility, naming, injection, and call conventions, follow `AGENTS/00-general/INSTRUCTIONS.md` and `AGENTS/reference/orm.md`.

Name policies as boolean predicates whenever possible. Use `is_...` or `has_...` for states and characteristics, and `can_...` for rights or permitted operations. Keep names specific: prefer `can_publish` or `is_in_editable_state` over `publishable`, `editable_state`, or a generic `can_update`.

Defined via `getActions()` inside the entity class:

```php
public static function getActions() {
  return [
    'init' => [
      'description' => 'Initialize report lines.',
      'policies'    => ['can_initialize'],
      'function'    => 'doInit'
    ]
  ];
}
```

Actions are triggered with:

```php
Report::create()->do('init');
```

Each mutating inline ORM action must declare named policies that validate all foreseeable business prerequisites before its function is invoked. The corresponding policies must be declared through `getPolicies()`.

### Preflight Policy Contract

Inline ORM actions declared through `getActions()` and implemented by `do*` methods use a preflight policy contract:

- Policies validate the current state, required values and relations, related-object compatibility, and the prerequisites of every targeted object before the action starts.
- Policies are side-effect-free: they may read or search, but they do not create, update, or delete business objects.
- For a collection action, the whole collection must comply before the first mutation.
- After policies pass, the `do*` method follows only the success path. It does not repeat predictable functional checks, deliberately abort, or return a partial business result.
- Predictable business failures are returned by policies with stable error keys, not thrown or caught by the action body.
- An inline ORM action contains no `try/catch` and does not start, commit, roll back, or otherwise manage an SQL transaction.
- Unexpected technical exceptions propagate to the framework's normal error handling.

If the required preconditions cannot be checked before mutation and the operation requires transactional or compensating behavior, stop and ask for guidance before implementing it as an inline ORM action. These rules do not automatically apply to standalone controllers under `actions/`, whose request-validation and error contract may require stable domain exceptions.

### ORM Actions and Synchronization Logic

When a model needs to run synchronization logic, prefer exposing it as an ORM action instead of calling a private helper directly.

Recommended pattern:

```php
public static function getActions() {
  return array_merge(parent::getActions(), [
    'sync_primary_lang' => [
      'description' => 'Synchronize the primary language.',
      'policies'    => ['can_sync_primary_lang'],
      'function'    => 'doSyncPrimaryLang'
    ]
  ]);
}
```

The `can_sync_primary_lang` policy must be declared through `getPolicies()` and must validate all prerequisites of the synchronization before `doSyncPrimaryLang()` is called.

Implement the logic in a `do*` method:

```php
protected static function doSyncPrimaryLang($self) {
  // synchronization logic
}
```

Every `function` declared by a new action entry must name a protected static method implemented in the same class. In callbacks and action methods, prefer `$self`, which carries the affected identifiers and current language; request additional injectable services only when needed.

Trigger the action from hooks by chaining on `$self`:

```php
protected static function onupdateLangId($self) {
  $self->do('sync_primary_lang');
}
```

Avoid bypassing the ORM action entry point:

```php
self::syncPrimaryLang($self);
```

Using ORM actions keeps business operations explicit, reusable, and consistent with the framework's execution model. It also makes synchronization behavior easier to trigger from other workflows, tests, controllers, or future batch operations.

### Avoid Model Helpers

Avoid adding model helper methods and class constants. A necessary value-generation or calculation method may be private static, use the `compute` prefix, and accept arbitrary arguments.

Avoid adding narrowly scoped helpers such as:

```php
public static function getUsedLangCodes(...)
public static function getPrimaryLangCode(...)
```

Prefer keeping business behavior inside model fields, actions, policies, or dedicated data providers depending on how the behavior is consumed.

For object behavior such as synchronization, use a named ORM action and invoke it through the ORM.

------

## 🎨 Views (`views/*.json`)

Views define how data is presented to users.
 They are stored as JSON files and named as:

```
{EntityBasename}.{ViewType}.{ViewName}.json
```

E.g. `Booking.form.default.json`, `User.list.default.json`

Each view must declare a `layout`, and optionally: `name`, `description`, `domain`, `filters`, `routes`, `header`, `actions`, `controller`, `access`, etc.

------

## 🧾 Form View Structure

Form views include:

- `layout.groups[]` → horizontal blocks
- `sections[]` → tabs within groups
- `rows[]` → contain `columns[]` which hold `items[]`

Items:

```json
{
  "type": "field",
  "value": "name",
  "width": 50,
  "readonly": false,
  "widget": {
    "type": "string"
  }
}
```

Widgets for relational fields may also define `view`, `domain`, or `header.actions` for nested configuration.

------

## 📄 List View Structure

Support:

- Sorting: `order`, `sort`
- Pagination: `limit`
- Filters: `filters[]`
- Grouping: `group_by[]`
- Aggregates: `operations`
- Header actions: `header.actions`
- Bulk selection actions: `header.selection`
- Export buttons: `exports[]`
- Advanced search: `advanced_search`

Items define columns:

```json
{
  "type": "field",
  "value": "status",
  "sortable": true,
  "widget": {
    "type": "select",
    "values": ["draft", "confirmed"]
  }
}
```

------

## 🧷 Widgets and Display Customization

Widgets control rendering of a field.

Examples:

```json
{
  "widget": {
    "type": "date",
    "usage": "datetime/short",
    "text_color": "#333",
    "icon": "calendar",
    "icon_position": "left"
  }
}
```

Widget styles supported:

- `text_color`, `background_color`, `text_weight`, `border_color`, `icon`, `padding`, etc.

------

## 🌍 Translations (i18n)

### Multilingual Fields

To make a field translatable:

```php
'name' => [ 'type' => 'string', 'multilang' => true ]
```

### Updating translations

```php
MyClass::create($fields, 'fr');
MyClass::ids($id)->update($fields, 'en');
```

---

### Class Translation Files

Translation files associated with ORM entities define all user-facing texts: labels, descriptions, help messages, view titles, section headers, workflow actions, route labels, error messages, and more.

They follow a strict JSON structure and must be placed at a precise location within the package.

---

#### 📁 File Location

```
packages/{package}/i18n/{lang}/{path?}/{Class}.json
```

- `{package}` = module name (e.g., `sale.booking`)
- `{lang}` = language code (e.g., `fr`, `en`, `nl`)
- `{path}` = path within the `class` folder of the package (might be absent)
- `{Class}` = ORM class name in CamelCase

Example:
```
packages/inventory/i18n/fr/server/Instance.json
```


---

#### 🧩 Global Structure

A translation file may contain **up to four main sections**:

```json
{
  "name": "",
  "plural": "",
  "description": "",
  "model": { ... },
  "view": { ... },
  "error": { ... }
}
```

Each section is detailed below.

---

#### 1. 🔤 Class Metadata

```json
{
  "name": "Reservation",
  "plural": "Reservations",
  "description": "Object representing a booking within the system."
}
```

- **name**: Singular label for the entity.
- **plural**: Plural label used in lists and menus.
- **description**: Functional description of the entity.

⚠️ Only these keys are allowed in the metadata block.

---

#### 2. 🧱 The `model` Block — ORM Fields

The `model` block contains one entry per **field** defined in the ORM class.

##### Generic Structure

```json
"model": {
  "{field}": {
    "label": "Field label",
    "description": "Functional description.",
    "help": "Help text displayed on hover or below the field.",
    "selection": {
      "key": "Label"
    }
  }
}
```

###### Field key details

| Key           | Required | Purpose                                              |
| ------------- | -------- | ---------------------------------------------------- |
| `label`       | ✔️        | User-facing field label                              |
| `description` | ✔️        | Short functional explanation                         |
| `help`        | ✔️        | Contextual help or usage hints                       |
| `selection`   | Optional | For fields with selectable values (`select`, `enum`) |

###### Supported cases

- ✔ Boolean fields
- ✔ Simple scalar fields (text, int, float, date, datetime…)
- ✔ Relations (`field_id`, `field_ids`)
- ✔ Computed fields
- ✔ Invisible/system fields (should still have translations)

---

#### 3. 🖥️ The `view` Block — UI Screens

The `view` block includes translations for **all UI views** associated with the entity:

- `form.*`
- `list.*`
- `chart.*`
- `dashboard.*`
- Others defined in the package

Each entry maps directly to a JSON view definition.

---

##### 3.1. Common View Keys

```json
"view": {
  "form.default": {
    "name": "View title",
    "description": "Displayed under the view title"
  }
}
```

###### Allowed keys

| Property      | Required | Description                     |
| ------------- | -------- | ------------------------------- |
| `name`        | ✔️        | Title of the view              |
| `description` | Optional | Short explanation               |
| `actions`     | Optional | Buttons/actions inside the view |
| `routes`      | Optional | Secondary view navigation       |
| `layout`      | Optional | Labels of form sections. Required if sections with ID are present in the view |

---

##### 3.2. Actions

Actions correspond to actionable buttons within a form view.

```json
"actions": {
  "action.confirm": {
    "label": "Confirm",
    "description": "Description of what the action does."
  }
}
```

Notes :

- Descriptions may include `\n\n` line breaks.
- Action names must **match** those defined in the `.json` view file.

---

##### 3.3. Routes (Secondary panels)

```json
"routes": {
  "item.booking.payments": {
    "label": "Payments"
  }
}
```

Routes correspond to internal navigation links displayed in the side panel of some views.

---

##### 3.4. Layout (Form sections)

When a form view (`*.form.default.json`) contains sections with explicit `id` values, their labels must also be translated in the corresponding i18n file.

```json
"layout": {
  "section.booking_info": {
    "label": "General information"
  }
}
```

Each section key must be translated, even if the original section has no descriptive text.
This ensures UI tabs/sections display localized captions alongside field and view titles.

Example:
```
"view": {
  "Task.form.default": {
    "name": "...",
    "layout": {
      "section.details": { "label": "Details" },
      "section.history": { "label": "History" }
    }
  }
}
```


---

##### 3.5. Lists — `list.*` Views

```json
"list.default": {
  "name": "Reservations",
  "exports": {
    "export.print.contract": { "label": "Print contract" }
  },
  "layout": {}
}
```

`layout` is often empty, as list column definitions usually come from technical JSON.

------

##### 3.6. Charts — `chart.*`

```json
"chart.occupancy": {
  "name": "Occupancy rate",
  "description": ""
}
```

Charts only require a `name` and optional `description`.

------

#### 4. 🚨 The `error` Block — Business Error Messages

The `error` block defines **all custom error messages**, grouped per field.

##### Generic structure

```json
"error": {
  "{field}": {
    "error_key": "Error message"
  }
}
```

##### Example

```json
"error": {
  "status": {
    "non_editable": "The reservation status does not allow editing.",
    "undefined_product_id": "The status cannot be changed if no product is defined."
  }
}
```

##### Global Errors

Errors not tied to a specific field go into:

```json
"errors": {
  "overbooking_detected": "Overbooking detected."
}
```

---

#### 🏁 Summary of All Supported Translation Elements

| Element               | Location            | Description            |
| --------------------- | ------------------- | ---------------------- |
| Singular/plural names | root                | `"name"`, `"plural"`   |
| Entity description    | root                | `"description"`        |
| Field labels          | `model`             | `label`                |
| Field descriptions    | `model`             | `description`          |
| Field help text       | `model`             | `help`                 |
| Selection values      | `model > selection` | Key → label            |
| View titles           | `view`              | `"name"`               |
| View descriptions     | `view`              | `"description"`        |
| Actions               | `view > actions`    | `label`, `description` |
| Routes                | `view > routes`     | `label`                |
| Layout sections       | `view > layout`     | Section labels         |
| List exports          | `view > exports`    | Exports label          |
| Chart titles          | `view > chart.*`    | name/description       |
| Field-level errors    | `error`             | Custom error messages  |
| Global errors         | `error > errors`    | Cross-field errors     |

---

#### 🧠 Guidelines

##### Required

- ✔ Always translate **label**, **description**, **help** for each field.
- ✔ Always include *every* field and view defined in the entity and its JSON views.
- ✔ Preserve the **exact key names** from model/view definitions.
- ✔ Keep text clear, concise, professional.

##### Formatting rules

- ✔ Use full sentences.
- ✔ Avoid unexplained abbreviations.
- ✔ When a text is intentionally empty → use `""`, never omit the key.
- ✔ Prefer English functional terms (e.g., "Booking", "Customer", "Status").


---

### View Documentation (optional)

Place `.md` files in `i18n/` to document what a view does.
 E.g. `Booking.list.default.md`

---

## 🌐 Environment Setup

To test and run the eQual-based projects:

### CLI execution for agents

Documentation and instruction examples intentionally use `./equal.run`.
When an agent actually runs an eQual CLI command, it should prefer the direct PHP entry point from the project root:

- On Windows with PowerShell: `php run.php --do=...`
- On Linux with Bash: `php run.php --do=...`

with the special chars escape rules that apply on the environment.

Keep the same controller flags and arguments as in the documented `./equal.run` examples. For example, an instruction written as `./equal.run --do=test_db-access` should be executed by an agent as `php run.php --do=test_db-access`.

When running commands from PowerShell, agents must also read and follow `AGENTS/00-general/POWERSHELL.md`, especially for UTF-8 JSON reads, JSON validation variables, quoting, `rg` usage, and Git output interpretation.

1. Clone eQual framework (version dev-2.0):

   ```
   git clone https://github.com/equalframework/equal.git
   cd equal
   git checkout dev-2.0
   ```

2. Set up your package:

   ```
   mv packages packages.core
   cp -r /path/to/your/repository ./packages
   cp -r packages.core/core packages/core
   ```

3. Initialize environment:

   ```
   ./equal.run --do=init_fs
   ./equal.run --do=test_fs-consistency
   ./equal.run --do=test_db-connectivity
   ./equal.run --do=init_db
   ./equal.run --do=test_db-access
   ./equal.run --do=init_package --package=core --ignore_platform
   ```

4. Run your package tests:

   ```
   ./equal.run --do=test_package-consistency --package=your_package
   ```

Ensure `equal` is the root directory, and your repository content is copied into the `packages/` folder.


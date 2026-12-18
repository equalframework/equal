# Documentation tooling

The eQual framework documentation is written in Markdown and rendered with MkDocs Material. This page describes how documentation is organized and validated in the framework repository. It does not define application-specific help content embedded in an eQual package.

## Source layout

Documentation sources are stored under **DOC/**:

~~~text
DOC/
├── _assets/
├── application-developers/
├── community/
├── help-support/
├── operations/
├── welcome/
├── index.md
├── mkdocs.yml
└── nav.yml
~~~

The documentation was imported as a Git subtree from a standalone documentation project. In that standalone layout, **mkdocs.yml** is beside a **docs/** directory. In this framework repository, the contents of that directory are flattened directly into **DOC/**. Consequently, the checked-in `docs_dir: docs` setting describes the standalone project and a temporary conventional layout is required to run MkDocs from this repository without modifying tracked files.

Edit files under **DOC/** normally. Do not run subtree synchronization or publishing commands unless the maintainers have explicitly requested that workflow.

## Toolchain

The configuration in [mkdocs.yml](../../mkdocs.yml) enables:

- the Material for MkDocs theme;
- full-text search;
- Mike integration for version selection;
- common Python-Markdown extensions;
- PyMdown extensions for admonitions, details, highlighted code, task lists, and other rich Markdown elements;
- custom styling from **DOC/_assets/css/extra.css**.

The repository does not pin the Python documentation dependencies. A local environment must provide at least MkDocs Material and Mike:

~~~bash
python3 -m venv .venv-docs
source .venv-docs/bin/activate
python -m pip install --upgrade pip
python -m pip install mkdocs-material mike
~~~

Keep the virtual environment outside commits. Because dependencies are not locked, a change in locally installed tool versions can alter warnings or rendered output; record the relevant versions when investigating a tool-specific difference:

~~~bash
mkdocs --version
python -m pip show mkdocs-material mike
~~~

## Preview from the framework repository

Stage a temporary standalone-style layout by copying the configuration and linking its expected **docs/** directory to this repository's **DOC/** directory:

~~~bash
docs_preview_dir=$(mktemp -d)
cp DOC/mkdocs.yml "$docs_preview_dir/mkdocs.yml"
ln -s "$PWD/DOC" "$docs_preview_dir/docs"
mkdocs serve --config-file "$docs_preview_dir/mkdocs.yml"
~~~

MkDocs serves the preview at http://127.0.0.1:8000 by default. Stop the server with **Ctrl+C**. The temporary directory can then be removed.

For a one-time build:

~~~bash
docs_build_dir=$(mktemp -d)
cp DOC/mkdocs.yml "$docs_build_dir/mkdocs.yml"
ln -s "$PWD/DOC" "$docs_build_dir/docs"
mkdocs build \
  --config-file "$docs_build_dir/mkdocs.yml" \
  --site-dir "$docs_build_dir/site"
~~~

The generated site is disposable output and must not be committed.

## Navigation

Navigation is currently declared in two files:

- [mkdocs.yml](../../mkdocs.yml) contains the complete MkDocs configuration and its **nav** section;
- [nav.yml](../../nav.yml) contains the same navigation tree as a standalone fragment.

There is no checked-in generator that synchronizes these files. When adding, moving, renaming, or removing a page, update both navigation trees in the same change. Keep labels, order, nesting, and paths identical.

The following check compares their parsed YAML structures. PyYAML is already installed as a MkDocs dependency:

~~~bash
python3 - <<'PY'
from pathlib import Path
import yaml

mkdocs_nav = yaml.safe_load(Path('DOC/mkdocs.yml').read_text())['nav']
standalone_nav = yaml.safe_load(Path('DOC/nav.yml').read_text())

if mkdocs_nav != standalone_nav:
    raise SystemExit('DOC/mkdocs.yml and DOC/nav.yml contain different navigation trees')
PY
~~~

Only add a page to navigation when it contains useful, reviewable content. An empty placeholder should remain unlisted.

## Writing conventions

Follow the surrounding documentation structure and the repository's [coding standards](../contribution-guide/coding-standards.md). In particular:

- use one level-one heading that describes the page;
- use sentence-style headings and concise paragraphs;
- use repository terminology and exact command, file, class, and controller names;
- use relative links between documentation pages and include the **.md** extension;
- store shared images and diagrams under **DOC/_assets/** and provide meaningful alternative text;
- give code fences an appropriate language identifier;
- distinguish commands that inspect state from commands that initialize, overwrite, publish, or delete state;
- never include secrets, access tokens, private URLs, production data, or sensitive logs.

Documentation should describe current behavior. When a claim depends on code or configuration, link to or name the source of truth and update both in the same change.

## Links and assets

Use relative links for pages that are part of the documentation site:

~~~markdown
[Code quality](code-quality.md)
[Package utilities](../../operations/deployment-environment/package-utilities.md)
~~~

Avoid directory-only links and extensionless Markdown links because MkDocs cannot always validate them. For repository files outside **DOC/**, use a stable repository URL; MkDocs otherwise interprets the path as a missing documentation page.

Place generally reusable assets under **DOC/_assets/**. Keep an asset beside a page only when it is tightly coupled to that page and the nearby section already follows that convention. Prefer source formats for maintainable diagrams when available, and update the rendered image together with its source.

## Validation

For every documentation change:

1. Review the rendered page, navigation position, headings, tables, code blocks, and admonitions.
2. Verify every new or changed relative link and image path.
3. Compare **mkdocs.yml** and **nav.yml** when navigation changed.
4. Run `git diff --check` to detect whitespace errors.
5. Build the documentation from the temporary layout.
6. Review the complete Git diff for generated files and unrelated changes.

The repository currently contains known link warnings outside this engineering-tooling section. A normal MkDocs build succeeds while a strict build treats those existing warnings as failures. Until the baseline is clean, use a normal build for local validation, run a strict build to inspect the full warning set, and do not introduce new warnings:

~~~bash
mkdocs build \
  --strict \
  --config-file "$docs_build_dir/mkdocs.yml" \
  --site-dir "$docs_build_dir/site-strict"
~~~

Do not silently dismiss a warning in a file touched by the current change. Fix it or explain why it cannot be resolved within the task's scope.

## Continuous integration and publishing

The current CircleCI workflow does not build or publish the documentation. Its PHP matrix, package tests, static analysis, and coverage checks therefore cannot detect a broken documentation link or navigation entry. Local documentation validation is required before submitting a change.

The configuration includes Mike and declares https://doc.equal.run/ as the site URL, but this repository contains no publishing job or documented deployment command. Do not assume that merging a change publishes the site, and do not run `mike deploy`, push a documentation branch, or modify hosting without an explicitly authorized release procedure.

If documentation validation or publication is automated in the future, add a dedicated workflow that:

- installs pinned documentation dependencies;
- checks navigation parity;
- builds in strict mode against a warning-free baseline;
- publishes only from an explicitly selected branch or tag;
- uses protected credentials and preserves prior published versions;
- documents preview, promotion, and rollback behavior.

## Review checklist

Before a documentation change is considered complete, confirm that:

- the content matches current repository behavior;
- destructive or stateful commands carry an appropriate warning;
- navigation files remain synchronized;
- new links and assets resolve;
- the page renders correctly with the configured extensions;
- no generated site, virtual environment, local configuration, or credential was added;
- related implementation and documentation changes are kept together.

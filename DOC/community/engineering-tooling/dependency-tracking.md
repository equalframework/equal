# Dependency tracking with Deptrac

Deptrac is a static-analysis tool for describing architectural layers and reporting dependencies that cross their permitted boundaries. A local root **deptrac.yaml** has been used as an initial experiment for understanding dependencies inside the eQual framework and the **core** package. The complete draft is copied below so this exploratory work is not lost while the tooling remains unimplemented.

!!! warning "Experimental only"

    This configuration preserves work in progress. It is not an implemented architecture policy, is not run by CircleCI, and is not a merge gate. Violations are expected, and the current rules must not be used by themselves to justify refactoring framework or **core** package code.

## Running the experiment

Deptrac is not a tracked project dependency. The repository ignores **composer.json**, **composer.lock**, and **vendor/**, so a developer who wants to run this experiment must install a compatible Deptrac binary locally using their preferred isolated setup.

If the local binary is available under **vendor/bin/**, run:

~~~bash
vendor/bin/deptrac --version
vendor/bin/deptrac analyse --config-file=deptrac.yaml
~~~

Record the version with the result because there is no repository-pinned version yet. Do not commit local Composer metadata or **vendor/** solely for this experiment.

The draft scans **lib/equal/** and **packages/core/** while excluding tests and vendor directories. Its provisional layers are:

| Layer | Current scope |
| --- | --- |
| **ORM** | General ORM implementation |
| **Usage** | ORM usages, **UsageFactory**, and **Field** |
| **Database** | Database code under **lib/equal/db/** |
| **Data** | Data code under **lib/equal/data/** |
| **Framework** | Remaining framework code under **lib/equal/** |
| **Models** | Model classes under **packages/core/classes/** |
| **Controllers** | **core** actions and data providers |

In the ruleset, each layer lists the other layers it may depend on. An unlisted dependency is reported when Deptrac can assign both sides to layers.

## Experimental configuration

The current starting point is:

~~~yaml
deptrac:
  paths:
    - ./lib/equal
    - ./packages/core

  exclude_files:
    - '#/tests/#'
    - '#/vendor/#'


  analyser:
    types:
      - class
      - function
      - file
      - use
      - class_superglobal
      - function_superglobal

  layers:
    - name: ORM
      collectors:
        - type: bool
          must:
            - type: directory
              value: 'lib/equal/orm/.*'
          must_not:
            - type: directory
              value: 'lib/equal/orm/usages/.*'
            - type: classLike
              value: '^equal\\orm\\(UsageFactory|Field)$'

    - name: Usage
      collectors:
        - type: directory
          value: 'lib/equal/orm/usages/.*'
        - type: classLike
          value: '^equal\\orm\\UsageFactory$'
        - type: classLike
          value: '^equal\\orm\\Field$'

    - name: Database
      collectors:
        - type: directory
          value: 'lib/equal/db/.*'

    - name: Data
      collectors:
        - type: directory
          value: 'lib/equal/data/.*'

    - name: Framework
      collectors:
        - type: directory
          value: 'lib/equal/(?!orm/|db/|data/).*'

    - name: Models
      collectors:
        - type: directory
          value: 'packages/core/classes/.*'

    - name: Controllers
      collectors:
        - type: directory
          value: 'packages/core/(actions|data)/.*'

  ruleset:
    ORM:
      - Database
      - Data
      - Framework
      - Models
      - Usage

    Database:
      - Framework

    Data:
      - Framework
      - Usage

    Usage:
      - Framework

    Framework:
      - ORM
      - Database
      - Data
      - Models

    Models:
      - ORM
      - Data
      - Framework
      - Database
      - Usage

    Controllers:
      - ORM
      - Database
      - Data
      - Framework
      - Models
      - Usage
~~~

The **Usage** collectors deliberately separate **UsageFactory** and **Field** from the general ORM layer. The **Framework** collector similarly excludes the ORM, database, and data directories because they have dedicated layers.

When the local **deptrac.yaml** draft changes materially, update this example so useful experimental work is retained in the repository documentation.

## Interpreting results

For each finding:

1. Confirm that the source and target were assigned to the intended layers.
2. Check whether a collector is too broad, too narrow, or overlapping.
3. Consider dynamic services, controllers, model names, and configuration references that static analysis may not represent completely.
4. Decide whether the result suggests a configuration correction, a provisional rule change, or a separately justified code change.

There is currently no accepted violation baseline or target count. Before Deptrac becomes enforceable, the layer ownership, collector coverage, existing findings, tool version, and CI behavior must be reviewed and documented. Until then, use it only as a manual report for architectural exploration.

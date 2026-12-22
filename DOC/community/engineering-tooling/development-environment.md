# Development environment

This page describes a local eQual development environment based on Docker Compose. It runs the framework with PHP 8.5 and Apache, MySQL 5.7, and a replaceable local SMTP capture service while mounting the repository into the **equal** container.

The setup is intended for development only. The example credentials, exposed database port, enabled development tools, and bind-mounted source tree are not suitable for production.

## Architecture

The environment contains three services:

| Service | Purpose | Host access |
| --- | --- | --- |
| **equal** | eQual, PHP 8.5, Apache, and optional Xdebug | http://localhost:8081 |
| **db** | MySQL 5.7 with persistent development data | localhost:33060 |
| **mail** | Replaceable local SMTP capture service and web interface | SMTP localhost:1040; UI http://localhost:8040 |

The application service is named **equal**, so Compose commands target `equal`. Docker Compose still generates a project-scoped container name, typically **equal-dev-equal-1**; the configuration does not force a global **container_name** that could collide with another checkout.

Containers communicate through the Compose network using service names. From the **equal** container, the database host is **db** and its port is **3306**. The host mapping **33060:3306** is only for tools running outside Docker.

### Is a database required?

A running database is not required to bootstrap eQual or execute controllers and services that do not access persistent entities. The database connection is opened lazily, when an operation actually requests persistent data.

A database is required for ORM reads and writes, package data imports, user-backed authentication, tracked access tokens, and applications such as the default core application that rely on persistent models. MySQL is therefore included in this development bundle as a convenient default, not as a requirement for every eQual use case.

For database-independent development, the Compose file can be customized to omit the **db** service, its **mysql_data** volume, and the **equal** service's **depends_on** entry. The database configuration values may remain present: they are only used when a database connection is requested. The local service can also be replaced with an external supported database by updating those values.

## Development files

The repository includes a ready-to-use development bundle:

~~~text
equal/
└── .docker/
    └── dev/
        ├── 000-default.conf
        ├── Dockerfile-8.5
        ├── docker-compose.yml
        └── setup.sh
~~~

The recommended post-clone workflow is to run **setup.sh**. It copies the templates to the repository root, asks for the local configuration, and creates a matching eQual configuration. The Compose template can also be used directly from **.docker/dev**; in that case, it mounts the repository through **../..**.

### Generate root Docker files

From the repository root, run the interactive setup:

~~~bash
./.docker/dev/setup.sh
~~~

The script asks for the PHP version, host ports, database credentials, mail catcher, Xdebug mode, and public host name. Press **Enter** to accept a displayed default. It then creates:

- **Dockerfile**
- **docker-compose.yml**
- **000-default.conf**
- **config/config.json**

The database, SMTP, and URL values in **config/config.json** match the generated Compose services. A new random authentication secret and cipher key are generated for the local instance. The file remains readable by Apache in the bind-mounted repository and is excluded from Git. Existing generated files are never overwritten unless **--force** is explicitly supplied.

Common parameters include:

~~~bash
./.docker/dev/setup.sh \
  --non-interactive \
  --php-version 8.5 \
  --http-port 8081 \
  --backend-host localhost \
  --db-port 33060 \
  --db-name equal \
  --db-user devuser \
  --db-password devpassword \
  --mailer mailpit \
  --xdebug-mode off
~~~

Run the help command for every available parameter:

~~~bash
./.docker/dev/setup.sh --help
~~~

Command-line values act as prompt defaults unless **--non-interactive** is supplied. This makes the same script suitable for both first-time setup and automated development environments. The **--mailer** option accepts **mailpit**, **mailhog**, or **smtp4dev** and adjusts the image, internal ports, and eQual SMTP configuration. Use **--target-dir** to generate files in another existing directory.

## Dockerfile

The included **.docker/dev/Dockerfile-8.5** contains:

~~~dockerfile
FROM php:8.5-apache

RUN apt-get update && apt-get install -y --no-install-recommends libfreetype6-dev libicu-dev libjpeg62-turbo-dev libonig-dev libpng-dev libpq-dev libtidy-dev libzip-dev unzip
RUN docker-php-ext-configure gd --with-freetype --with-jpeg
RUN docker-php-ext-install -j4 bcmath ftp gd intl mbstring mysqli pdo_mysql pgsql tidy zip
RUN pecl install xdebug && docker-php-ext-enable xdebug
RUN a2enmod rewrite

RUN printf '%s\n' 'xdebug.start_with_request=yes' 'xdebug.client_host=host.docker.internal' 'xdebug.client_port=9003' > /usr/local/etc/php/conf.d/xdebug-development.ini

WORKDIR /var/www/html

EXPOSE 80

CMD ["apache2-foreground"]
~~~

Database credentials do not belong in the PHP image. They are runtime configuration and are declared in **docker-compose.yml** instead.

The official PHP 8.5 Apache image already provides Zend OPcache. It is intentionally omitted from **docker-php-ext-install**; attempting to build it again causes the image build to fail.

Xdebug is installed in the image, but its features are controlled at runtime with **XDEBUG_MODE**. With **XDEBUG_MODE=off**, the extension does not collect coverage or start debugging.

## Docker Compose

The included **.docker/dev/docker-compose.yml** contains:

~~~yaml
name: equal-dev

services:
  equal:
    build:
      context: .
      dockerfile: Dockerfile
    ports:
      - "8081:80"
    volumes:
      - ../..:/var/www/html
      - ./000-default.conf:/etc/apache2/sites-available/000-default.conf:ro
    depends_on:
      db:
        condition: service_healthy
    environment:
      EQ_DB_HOST: db
      EQ_DB_PORT: "3306"
      EQ_DB_USER: "devuser"
      EQ_DB_PASS: "devpassword"
      EQ_DB_NAME: "equal"
      XDEBUG_MODE: "${XDEBUG_MODE:-off}"
    extra_hosts:
      - "host.docker.internal:host-gateway"
    command: /bin/bash -c "a2ensite 000-default.conf && apache2-foreground"

  db:
    image: mysql:5.7
    ports:
      - "33060:3306"
    environment:
      MYSQL_ROOT_PASSWORD: "rootpassword"
      MYSQL_DATABASE: "equal"
      MYSQL_USER: "devuser"
      MYSQL_PASSWORD: "devpassword"
    volumes:
      - mysql_data:/var/lib/mysql
    healthcheck:
      test: ["CMD", "mysqladmin", "ping", "-h", "localhost", "-prootpassword"]
      interval: 5s
      timeout: 5s
      retries: 20

  mail:
    image: axllent/mailpit
    ports:
      - "127.0.0.1:1040:1025"
      - "127.0.0.1:8040:8025"

volumes:
  mysql_data:
~~~

The **extra_hosts** entry makes **host.docker.internal** resolve to the host on Linux Docker Engine. Docker Desktop already provides this name, and accepts the same declaration.

Xdebug initiates an outbound connection from PHP to the IDE. Publishing container port 9003 is therefore unnecessary; configure the IDE to listen on host port 9003.

## Apache virtual host

The included **.docker/dev/000-default.conf** contains:

~~~apache
<VirtualHost *:80>
    ServerName equal.local
    DocumentRoot /var/www/html/public

    <Directory /var/www/html/public>
        AllowOverride All
        Require all granted
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/equal-error.log
    CustomLog ${APACHE_LOG_DIR}/equal-access.log combined
</VirtualHost>
~~~

The public entry point is **/var/www/html/public**. Do not expose the repository root as the Apache document root.

## Start the environment

After the setup script completes, build and start the services from the repository root:

~~~bash
./.docker/dev/setup.sh
docker compose up --build -d
~~~

When upgrading an environment created before the service was renamed from **php** to **equal**, remove the obsolete service container while starting the replacement:

~~~bash
docker compose up --build -d --remove-orphans
~~~

This keeps the named database volume. Do not add **-v** unless the database data should also be deleted.

Advanced users can instead use the tracked templates directly, provided they create a matching **config/config.json** themselves:

~~~bash
cd .docker/dev
docker compose up --build -d
~~~

Inspect their status:

~~~bash
docker compose ps
~~~

Follow eQual, PHP, and Apache output:

~~~bash
docker compose logs -f equal
~~~

## Configure eQual

eQual reads database environment variables named **EQ_DB_HOST**, **EQ_DB_PORT**, **EQ_DB_USER**, **EQ_DB_PASS**, and **EQ_DB_NAME**. **MYSQL_HOST** is not an eQual configuration variable.

The setup script creates **config/config.json** with the selected database credentials, public URLs, SMTP service, and fresh local secret keys. The database connection always uses **db:3306** inside the Compose network, independently of the MySQL port exposed on the host.

The generated connection-related values are equivalent to:

~~~json
{
    "DB_DBMS": "MYSQL",
    "DB_HOST": "db",
    "DB_PORT": 3306,
    "DB_USER": "devuser",
    "DB_PASSWORD": "devpassword",
    "DB_NAME": "equal",
    "BACKEND_URL": "http://localhost:8081",
    "REST_API_URL": "http://localhost:8081/",
    "EMAIL_TRANSPORT": "smtp",
    "EMAIL_SMTP_HOST": "mail",
    "EMAIL_SMTP_PORT": "1025",
    "EMAIL_SMTP_ENCRYPT": ""
}
~~~

If the tracked Compose templates are used without the setup script, generate the configuration from inside the container with explicit Docker values:

~~~bash
docker compose exec equal php run.php --do=core_config_generate --scheme=http --domain_name=localhost:8081 --dbms=MYSQL --db_host=db --db_port=3306 --db_name=equal --db_username=devuser --db_password=devpassword
~~~

The generator deliberately refuses to overwrite an existing configuration file.

## Initialize eQual

Initialize filesystem permissions:

~~~bash
docker compose exec equal php run.php --do=init_fs
docker compose exec equal php run.php --do=test_fs-consistency
~~~

This is sufficient for controllers and services that do not use persistent entities. Skip the following database commands when no database-backed behavior is needed.

To use persistent models or the default core application, verify database access and initialize the database and core package:

~~~bash
docker compose exec equal php run.php --do=test_db-connectivity
docker compose exec equal php run.php --do=init_db
docker compose exec equal php run.php --do=init_package --package=core --import=true
~~~

Then open http://localhost:8081.

## Local email testing

eQual only needs an SMTP endpoint; it does not depend on a specific mail-capture product. The Compose service is deliberately named **mail** so its implementation can be replaced without changing the SMTP hostname used by PHP.

The main Compose example uses [Mailpit](https://mailpit.axllent.org/docs/install/docker/), whose default ports are 1025 for SMTP and 8025 for its web interface:

| Setting | Value |
| --- | --- |
| SMTP host from PHP | **mail** |
| SMTP port from PHP | **1025** |
| Encryption | Disabled |
| Authentication | Not required |
| Web interface | http://localhost:8040 |

Only the web interface needs to be published for normal container-to-container development. The example also publishes SMTP on host port 1040 for optional testing from tools outside Docker. Both host ports are bound to **127.0.0.1** so the development inbox is not exposed to the local network.

### Alternative mail-capture services

Several open-source SMTP capture tools can fill the same role:

| Tool | Docker image | SMTP port in container | Web port in container | Notes |
| --- | --- | --- | --- | --- |
| [Mailpit](https://mailpit.axllent.org/) | **axllent/mailpit** | 1025 | 8025 | Default example; supports a web UI, API, optional persistence, TLS, and forwarding |
| [MailHog](https://github.com/mailhog/MailHog) | **mailhog/mailhog** | 1025 | 8025 | Uses the same ports as Mailpit and can replace it without changing eQual settings |
| [smtp4dev](https://smtp4dev.com/) | **rnwood/smtp4dev:v3** | 25 | 80 | Provides a web UI and additional mail protocols; requires different internal ports |

MailHog can replace Mailpit by changing only the image:

~~~yaml
  mail:
    image: mailhog/mailhog
    ports:
      - "127.0.0.1:1040:1025"
      - "127.0.0.1:8040:8025"
~~~

Because the service remains named **mail** and both products listen on the same container ports, the PHP-side SMTP host and port remain **mail:1025**.

smtp4dev uses different container ports:

~~~yaml
  mail:
    image: rnwood/smtp4dev:v3
    ports:
      - "127.0.0.1:1040:25"
      - "127.0.0.1:8040:80"
    volumes:
      - smtp4dev_data:/smtp4dev

volumes:
  mysql_data:
  smtp4dev_data:
~~~

With smtp4dev, configure eQual to use SMTP host **mail** and port **25**. The host URLs remain http://localhost:8040 for the web interface and localhost:1040 for optional host-side SMTP.

### External SMTP services

The local capture container is optional. A developer can remove the **mail** service and use any reachable SMTP server or sandbox provider by setting the eQual email configuration for that environment.

Do not commit SMTP usernames, passwords, API keys, or production recipient data. Prefer environment-specific configuration or a local ignored configuration file. A capture service is safer for routine development because it prevents accidental delivery to real recipients.

## Xdebug

Xdebug is disabled by default in the Compose example. Start or recreate the **equal** service with debug mode enabled:

~~~bash
XDEBUG_MODE=debug docker compose up -d --force-recreate equal
~~~

Configure the IDE to:

- listen for Xdebug 3 connections on port 9003;
- map the repository root to **/var/www/html** in the container;
- accept the **host.docker.internal** client connection.

Return to the normal low-overhead mode with:

~~~bash
XDEBUG_MODE=off docker compose up -d --force-recreate equal
~~~

For code coverage, use **XDEBUG_MODE=coverage** only for the instrumented test process. See [Code coverage](code-coverage.md).

## Running quality checks

Execute commands inside the **equal** container so they use the same PHP version and extensions as the web application:

~~~bash
docker compose exec equal php -v
docker compose exec equal php -l packages/core/actions/config/format-php.php
docker compose exec equal php run.php --do=test_package-consistency --level=error --package=core
docker compose exec equal php run.php --do=test_package --package=core --scope='*'
~~~

See [Code quality](code-quality.md) for the roles of syntax validation, PHPStan, package consistency, tests, and formatting.

## Data persistence and cleanup

The **mysql_data** named volume preserves the database when containers stop:

~~~bash
docker compose down
~~~

To rebuild the eQual image after changing the Dockerfile:

~~~bash
docker compose build --no-cache equal
docker compose up -d
~~~

The following command also deletes the MySQL volume and all development data:

~~~bash
docker compose down -v
~~~

Use **down -v** only when a complete, irreversible local database reset is intended.

## Troubleshooting

### Database connection fails

From the **equal** container, use host **db** and port **3306**, not **localhost**, **127.0.0.1**, or host port **33060**. Check container health with:

~~~bash
docker compose ps
docker compose logs db
docker compose exec equal php run.php --do=test_db-connectivity
~~~

### Apache returns a forbidden or routing error

Confirm that:

- **000-default.conf** is mounted at the expected path;
- **a2enmod rewrite** ran during the image build;
- Apache uses **/var/www/html/public** as its document root;
- the repository bind mount is readable by the container.

### Xdebug does not connect

Confirm that the **equal** service was recreated with **XDEBUG_MODE=debug**, the IDE listens on port 9003, and **host.docker.internal** resolves inside the container:

~~~bash
docker compose exec equal php --ri xdebug
docker compose exec equal getent hosts host.docker.internal
~~~

### Bind-mounted files have permission problems

Container and host users can have different numeric user IDs. Avoid broad permission changes on the repository. Prefer adjusting the container user for the local platform or applying permissions only to eQual runtime directories that must be writable.

## Keeping the environment current

When the supported PHP or database matrix changes:

- update the Dockerfile base image;
- rebuild without cache;
- verify required PHP extensions;
- rerun filesystem, database, package consistency, and test commands;
- update this page and [CI/CD for the eQual repository](ci-cd.md) when the documented environment no longer matches repository validation.

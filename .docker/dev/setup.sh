#!/usr/bin/env bash

set -euo pipefail

script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
repository_root=$(CDPATH= cd -- "$script_dir/../.." && pwd)
target_dir=$repository_root

php_version=8.5
http_port=8081
backend_host=localhost
db_host_port=33060
smtp_host_port=1040
mail_ui_port=8040
db_root_password=rootpassword
db_name=equal
db_user=devuser
db_password=devpassword
server_name=equal.local
xdebug_mode=off
mailer=mailpit
project_name=equal-dev
interactive=true
force=false

usage() {
    printf '%s\n' \
        'Usage: .docker/dev/setup.sh [options]' \
        '' \
        'Prepare a cloned eQual repository for local Docker development.' \
        'By default, the script asks for configuration values interactively.' \
        '' \
        'Options:' \
        '  --target-dir DIR           Output directory (default: repository root)' \
        '  --php-version VERSION      PHP major.minor version (default: 8.5)' \
        '  --http-port PORT           Host HTTP port (default: 8081)' \
        '  --backend-host HOST        Host used in public URLs (default: localhost)' \
        '  --db-port PORT             Host MySQL port (default: 33060)' \
        '  --smtp-port PORT           Host SMTP port (default: 1040)' \
        '  --mail-ui-port PORT        Host mail UI port (default: 8040)' \
        '  --db-root-password VALUE   MySQL root password' \
        '  --db-name VALUE            Development database name' \
        '  --db-user VALUE            Development database user' \
        '  --db-password VALUE        Development database password' \
        '  --server-name HOST         Apache ServerName (default: equal.local)' \
        '  --xdebug-mode MODE         Default Xdebug mode (default: off)' \
        '  --mailer NAME              mailpit, mailhog, or smtp4dev' \
        '  --project-name NAME        Docker Compose project name' \
        '  --non-interactive          Use defaults and command-line values without prompts' \
        '  --force                    Overwrite existing generated files' \
        '  -h, --help                 Show this help'
}

fail() {
    printf 'ERROR: %s\n' "$1" >&2
    exit 1
}

require_value() {
    [[ $# -ge 2 && -n $2 ]] || fail "Missing value for $1."
}

prompt_value() {
    local label=$1
    local variable=$2
    local current=${!variable}
    local answer

    read -r -p "$label [$current]: " answer
    if [[ -n $answer ]]; then
        printf -v "$variable" '%s' "$answer"
    fi
}

prompt_secret() {
    local label=$1
    local variable=$2
    local answer

    read -r -s -p "$label [press Enter to keep the default]: " answer
    printf '\n'
    if [[ -n $answer ]]; then
        printf -v "$variable" '%s' "$answer"
    fi
}

validate_port() {
    local name=$1
    local value=$2
    [[ $value =~ ^[0-9]+$ ]] || fail "$name must be an integer."
    (( value >= 1 && value <= 65535 )) || fail "$name must be between 1 and 65535."
}

validate_token() {
    local name=$1
    local value=$2
    [[ $value =~ ^[A-Za-z0-9_.@%+=:,/-]+$ ]] || fail "$name contains unsupported characters."
}

validate_identifier() {
    local name=$1
    local value=$2
    [[ $value =~ ^[A-Za-z0-9_][A-Za-z0-9_.-]*$ ]] || fail "$name contains unsupported characters."
}

validate_unique_ports() {
    local names=('HTTP port' 'Database port' 'SMTP port' 'Mail UI port')
    local values=("$http_port" "$db_host_port" "$smtp_host_port" "$mail_ui_port")
    local first
    local second

    for (( first = 0; first < ${#values[@]}; first++ )); do
        for (( second = first + 1; second < ${#values[@]}; second++ )); do
            if [[ ${values[$first]} == ${values[$second]} ]]; then
                fail "${names[$first]} and ${names[$second]} cannot both use ${values[$first]}."
            fi
        done
    done
}

random_hex() {
    od -An -N32 -tx1 /dev/urandom | tr -d ' \n'
}

while (( $# > 0 )); do
    case "$1" in
        --target-dir)
            require_value "$@"
            target_dir=$2
            shift 2
            ;;
        --php-version)
            require_value "$@"
            php_version=$2
            shift 2
            ;;
        --http-port)
            require_value "$@"
            http_port=$2
            shift 2
            ;;
        --backend-host)
            require_value "$@"
            backend_host=$2
            shift 2
            ;;
        --db-port)
            require_value "$@"
            db_host_port=$2
            shift 2
            ;;
        --smtp-port)
            require_value "$@"
            smtp_host_port=$2
            shift 2
            ;;
        --mail-ui-port)
            require_value "$@"
            mail_ui_port=$2
            shift 2
            ;;
        --db-root-password)
            require_value "$@"
            db_root_password=$2
            shift 2
            ;;
        --db-name)
            require_value "$@"
            db_name=$2
            shift 2
            ;;
        --db-user)
            require_value "$@"
            db_user=$2
            shift 2
            ;;
        --db-password)
            require_value "$@"
            db_password=$2
            shift 2
            ;;
        --server-name)
            require_value "$@"
            server_name=$2
            shift 2
            ;;
        --xdebug-mode)
            require_value "$@"
            xdebug_mode=$2
            shift 2
            ;;
        --mailer)
            require_value "$@"
            mailer=$2
            shift 2
            ;;
        --project-name)
            require_value "$@"
            project_name=$2
            shift 2
            ;;
        --non-interactive)
            interactive=false
            shift
            ;;
        --force)
            force=true
            shift
            ;;
        -h|--help)
            usage
            exit 0
            ;;
        *)
            fail "Unknown option: $1"
            ;;
    esac
done

[[ -d $target_dir ]] || fail "Target directory does not exist: $target_dir"
target_dir=$(CDPATH= cd -- "$target_dir" && pwd)

if [[ $interactive == true ]]; then
    [[ -t 0 ]] || fail 'Interactive input is unavailable. Use --non-interactive and provide values as options.'

    printf '%s\n' \
        'eQual Docker development setup' \
        'Press Enter to accept the value shown between brackets.' \
        ''

    prompt_value 'Docker Compose project name' project_name
    prompt_value 'PHP version' php_version
    prompt_value 'Public host name' backend_host
    prompt_value 'HTTP host port' http_port
    prompt_value 'Apache ServerName' server_name
    prompt_value 'MySQL host port' db_host_port
    prompt_value 'Database name' db_name
    prompt_value 'Database user' db_user
    prompt_secret 'Database user password' db_password
    prompt_secret 'MySQL root password' db_root_password
    prompt_value 'Mail catcher (mailpit, mailhog, or smtp4dev)' mailer
    prompt_value 'SMTP host port' smtp_host_port
    prompt_value 'Mail web UI host port' mail_ui_port
    prompt_value 'Default Xdebug mode' xdebug_mode

    printf '\nConfiguration summary:\n'
    printf '  Target directory: %s\n' "$target_dir"
    printf '  Application URL:  http://%s:%s\n' "$backend_host" "$http_port"
    printf '  Database:         %s@db:3306/%s (host port %s)\n' "$db_user" "$db_name" "$db_host_port"
    printf '  Mail catcher:     %s (SMTP host port %s, UI port %s)\n' "$mailer" "$smtp_host_port" "$mail_ui_port"
    printf '  Xdebug mode:      %s\n' "$xdebug_mode"

    read -r -p 'Create the development files? [Y/n]: ' confirmation
    case "$confirmation" in
        ''|y|Y|yes|YES|Yes)
            ;;
        *)
            printf '%s\n' 'Setup cancelled.'
            exit 0
            ;;
    esac
fi

[[ $php_version =~ ^[0-9]+\.[0-9]+$ ]] || fail 'PHP version must use major.minor format, for example 8.5.'
dockerfile_template=$script_dir/Dockerfile-$php_version
[[ -f $dockerfile_template ]] || fail "Dockerfile template does not exist: $dockerfile_template"
validate_port 'HTTP port' "$http_port"
validate_port 'Database port' "$db_host_port"
validate_port 'SMTP port' "$smtp_host_port"
validate_port 'Mail UI port' "$mail_ui_port"
validate_unique_ports
validate_token 'Database root password' "$db_root_password"
validate_identifier 'Database name' "$db_name"
validate_identifier 'Database user' "$db_user"
validate_token 'Database password' "$db_password"
[[ $backend_host =~ ^[A-Za-z0-9][A-Za-z0-9.-]*$ ]] || fail 'Public host name is invalid.'
[[ $server_name =~ ^[A-Za-z0-9][A-Za-z0-9.-]*$ ]] || fail 'Server name is invalid.'
[[ $xdebug_mode == off || $xdebug_mode =~ ^[a-z]+(,[a-z]+)*$ ]] || fail 'Xdebug mode is invalid.'
[[ $project_name =~ ^[A-Za-z0-9][A-Za-z0-9_-]*$ ]] || fail 'Project name is invalid.'

case "$mailer" in
    mailpit)
        mail_image=axllent/mailpit
        mail_smtp_port=1025
        mail_web_port=8025
        ;;
    mailhog)
        mail_image=mailhog/mailhog
        mail_smtp_port=1025
        mail_web_port=8025
        ;;
    smtp4dev)
        mail_image=rnwood/smtp4dev:v3
        mail_smtp_port=25
        mail_web_port=80
        ;;
    *)
        fail 'Mailer must be mailpit, mailhog, or smtp4dev.'
        ;;
esac

for output_file in Dockerfile docker-compose.yml 000-default.conf config/config.json; do
    if [[ -e $target_dir/$output_file && $force != true ]]; then
        fail "$target_dir/$output_file already exists. Use --force to overwrite generated files."
    fi
done

temp_dir=$(mktemp -d /tmp/equal-dev-setup.XXXXXX)
trap 'rm -rf "$temp_dir"' EXIT

cp "$dockerfile_template" "$temp_dir/Dockerfile"
cp "$script_dir/docker-compose.yml" "$temp_dir/docker-compose.yml"
cp "$script_dir/000-default.conf" "$temp_dir/000-default.conf"

sed -i "s|^FROM php:.*-apache$|FROM php:$php_version-apache|" "$temp_dir/Dockerfile"

sed -i \
    -e "s|^name: .*$|name: $project_name|" \
    -e "s|^      - \"8081:80\"$|      - \"$http_port:80\"|" \
    -e 's|^      - ../..:/var/www/html$|      - .:/var/www/html|' \
    -e "s|^      EQ_DB_USER: .*$|      EQ_DB_USER: \"$db_user\"|" \
    -e "s|^      EQ_DB_PASS: .*$|      EQ_DB_PASS: \"$db_password\"|" \
    -e "s|^      EQ_DB_NAME: .*$|      EQ_DB_NAME: \"$db_name\"|" \
    -e "s|^      XDEBUG_MODE: .*$|      XDEBUG_MODE: \"\${XDEBUG_MODE:-$xdebug_mode}\"|" \
    -e "s|^      - \"33060:3306\"$|      - \"$db_host_port:3306\"|" \
    -e "s|^      MYSQL_ROOT_PASSWORD: .*$|      MYSQL_ROOT_PASSWORD: \"$db_root_password\"|" \
    -e "s|^      MYSQL_DATABASE: .*$|      MYSQL_DATABASE: \"$db_name\"|" \
    -e "s|^      MYSQL_USER: .*$|      MYSQL_USER: \"$db_user\"|" \
    -e "s|^      MYSQL_PASSWORD: .*$|      MYSQL_PASSWORD: \"$db_password\"|" \
    -e "s|-prootpassword\"]$|-p$db_root_password\"]|" \
    -e "s|^    image: axllent/mailpit$|    image: $mail_image|" \
    -e "s|^      - \"127.0.0.1:1040:1025\"$|      - \"127.0.0.1:$smtp_host_port:$mail_smtp_port\"|" \
    -e "s|^      - \"127.0.0.1:8040:8025\"$|      - \"127.0.0.1:$mail_ui_port:$mail_web_port\"|" \
    "$temp_dir/docker-compose.yml"

sed -i "s|^    ServerName .*$|    ServerName $server_name|" "$temp_dir/000-default.conf"

auth_secret_key=$(random_hex)
cipher_key=$(random_hex)
application_url=http://$backend_host:$http_port

cat > "$temp_dir/config.json" <<EOF
{
    "ENV_MODE": "development",
    "DEFAULT_PACKAGE": "core",
    "DB_REPLICATION": "NO",
    "DB_DBMS": "MYSQL",
    "DB_HOST": "db",
    "DB_PORT": 3306,
    "DB_CHARSET": "utf8mb4",
    "DB_COLLATION": "utf8mb4_unicode_ci",
    "DB_USER": "$db_user",
    "DB_PASSWORD": "$db_password",
    "DB_NAME": "$db_name",
    "AUTH_SECRET_KEY": "$auth_secret_key",
    "AUTH_ACCESS_TOKEN_VALIDITY": 3600,
    "AUTH_TOKEN_HTTPS": false,
    "CIPHER_KEY": "$cipher_key",
    "BACKEND_URL": "$application_url",
    "REST_API_URL": "$application_url/",
    "EMAIL_TRANSPORT": "smtp",
    "EMAIL_SMTP_HOST": "mail",
    "EMAIL_SMTP_PORT": "$mail_smtp_port",
    "EMAIL_SMTP_ENCRYPT": ""
}
EOF

if command -v php >/dev/null 2>&1; then
    php -r '
        $contents = file_get_contents($argv[1]);
        json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    ' "$temp_dir/config.json"
elif command -v jq >/dev/null 2>&1; then
    jq empty "$temp_dir/config.json"
fi

if command -v docker >/dev/null 2>&1; then
    docker compose -f "$temp_dir/docker-compose.yml" config --quiet
fi

mkdir -p "$target_dir/config"
install -m 0644 "$temp_dir/Dockerfile" "$target_dir/Dockerfile"
install -m 0644 "$temp_dir/docker-compose.yml" "$target_dir/docker-compose.yml"
install -m 0644 "$temp_dir/000-default.conf" "$target_dir/000-default.conf"
install -m 0644 "$temp_dir/config.json" "$target_dir/config/config.json"

printf '\n'
printf '%s\n' \
    "Development files written to $target_dir." \
    "eQual configuration written to $target_dir/config/config.json." \
    "Mail service: $mailer; eQual uses mail:$mail_smtp_port." \
    '' \
    'Start and initialize the environment:' \
    "  cd '$target_dir'" \
    '  docker compose up --build -d' \
    '  docker compose exec equal php run.php --do=init_fs' \
    '  docker compose exec equal php run.php --do=test_fs-consistency' \
    '  docker compose exec equal php run.php --do=test_db-connectivity' \
    '  docker compose exec equal php run.php --do=init_db' \
    '  docker compose exec equal php run.php --do=init_package --package=core --import=true' \
    '' \
    "Then open $application_url and the mail UI at http://$backend_host:$mail_ui_port."

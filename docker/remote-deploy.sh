#!/usr/bin/env bash
#
# Server-side half of deploy.sh. Runs inside the git checkout on the server
# (deploy.sh has already moved it to the latest commit of the branch).
#
#   remote-deploy.sh deploy [--app-url URL] [--public-port N] [--app-image IMAGE] [--build]
#                                     pull the image, back up, restart (migrations run on start)
#   remote-deploy.sh backup           database dump + invoice and order files into backups/
#   remote-deploy.sh restore FILE     restore backups/db-*.sql.gz or backups/files-*.tar.gz
#   remote-deploy.sh status           docker compose ps
#   remote-deploy.sh logs             follow container logs
#
# Image source. With APP_IMAGE set in .env (e.g. ghcr.io/<owner>/meridian-portal), a deploy
# pulls ${APP_IMAGE}:${APP_TAG}: the image CI built and tested for this commit. APP_TAG
# defaults to the commit this checkout is on. Without APP_IMAGE, or with --build, the image
# is built here from the Dockerfile. A private GHCR package needs `docker login ghcr.io` once.
#
# Roll back to an earlier image:   APP_TAG=<commit sha> bash docker/remote-deploy.sh deploy
#
# The data (PostgreSQL, Redis and files) lives in Docker volumes. A deploy never touches them:
# it only replaces containers and images. Never run `docker compose down -v` here.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

KEEP=${KEEP:-30}
LOCAL_IMAGE=meridian-portal-app

die() {
    printf 'remote-deploy: %s\n' "$*" >&2
    exit 1
}

info() {
    printf '  -> %s\n' "$*"
}

mode=${1:-deploy}
[[ $# -eq 0 ]] || shift

app_url=
public_port=
app_image=
force_build=0
restore_file=
if [[ $mode == restore ]]; then
    restore_file=${1:?restore needs a backups/ file}
    shift
fi
while (($#)); do
    case $1 in
        --app-url)
            app_url=${2:?--app-url needs a value}
            shift
            ;;
        --public-port)
            public_port=${2:?--public-port needs a value}
            shift
            ;;
        --app-image)
            app_image=${2:?--app-image needs a value}
            shift
            ;;
        --build) force_build=1 ;;
        *) die "unknown argument: $1" ;;
    esac
    shift
done

[[ -z $app_url || $app_url =~ ^https?://[A-Za-z0-9._:/-]+$ ]] || die "invalid --app-url: $app_url"
[[ -z $public_port || $public_port =~ ^[0-9]{1,5}$ ]] || die "invalid --public-port: $public_port"
[[ -z $app_image || $app_image =~ ^[a-z0-9._/:-]+$ ]] || die "invalid --app-image: $app_image"
[[ $KEEP =~ ^[1-9][0-9]*$ ]] || die "KEEP must be a positive number (got: $KEEP)"

COMPOSE=(docker compose)

require_docker() {
    docker compose version >/dev/null 2>&1 \
        || die 'Docker Compose v2 is required and this user must be able to run docker (docker group).'
}

take_lock() {
    command -v flock >/dev/null 2>&1 || die 'flock (util-linux) is required'
    exec 9>.deploy.lock
    flock -n 9 || die 'another deploy, backup or restore is already running'
}

# Reads KEY from .env (last assignment wins, surrounding quotes removed).
env_value() {
    local value
    value=$(grep -E "^$1=" .env 2>/dev/null | tail -1 | cut -d= -f2-) || true
    value=${value#\"}
    value=${value%\"}
    printf '%s' "$value"
}

set_env_value() {
    if grep -q "^$1=" .env; then
        sed -i "s|^$1=.*|$1=$2|" .env
    else
        printf '%s=%s\n' "$1" "$2" >>.env
    fi
}

app_container() {
    "${COMPOSE[@]}" ps --all --quiet app 2>/dev/null | head -1
}

app_running() {
    [[ -n $("${COMPOSE[@]}" ps --status running --quiet app 2>/dev/null) ]]
}

# Decides which image a deploy installs and exports what compose.yaml needs.
# Sets image_source to "registry" or "build".
image_source=build
choose_image() {
    APP_IMAGE=${APP_IMAGE:-$(env_value APP_IMAGE)}
    if [[ -n $APP_IMAGE ]] && ((!force_build)); then
        [[ $APP_IMAGE =~ ^[a-z0-9._/:-]+$ ]] || die "APP_IMAGE must be a lowercase image name (got: $APP_IMAGE)"
        APP_TAG=${APP_TAG:-$(git rev-parse HEAD 2>/dev/null)} || true
        [[ $APP_TAG =~ ^[A-Za-z0-9_.-]{1,128}$ ]] || die 'cannot tell which image to deploy: set APP_TAG or run from the git checkout'
        image_source=registry
    else
        # Building always takes the code of this checkout, so an older tag cannot be honoured.
        [[ -z ${APP_TAG:-} ]] || die 'APP_TAG needs APP_IMAGE: images built on the server are not kept per commit'
        APP_IMAGE=$LOCAL_IMAGE
        APP_TAG=latest
    fi
    export APP_IMAGE APP_TAG
}

# Everything except a deploy keeps the image that is installed now. After a rollback that is not
# the commit of this checkout, and starting the newer image would undo the rollback.
keep_installed_image() {
    local container image
    container=$(app_container)
    [[ -n $container ]] || die 'the stack is not installed yet, run a deploy first'
    image=$(docker inspect --format '{{.Config.Image}}' "$container")
    APP_IMAGE=${image%:*}
    APP_TAG=${image##*:}
    export APP_IMAGE APP_TAG
}

ensure_env() {
    [[ -f .env ]] && return 0
    [[ -f .env.docker.example ]] || die '.env.docker.example is missing from the checkout'
    [[ -n $app_url ]] || die 'the first deploy needs the public URL: set DEPLOY_APP_URL (or pass --app-url)'
    command -v openssl >/dev/null 2>&1 || die 'openssl is required to generate the first passwords'
    # New passwords would not match the ones stored in an existing database volume.
    if [[ -n $(docker volume ls --quiet --filter "label=com.docker.compose.project=${COMPOSE_PROJECT_NAME:-meridian-portal}" --filter 'label=com.docker.compose.volume=postgres_data') ]]; then
        die '.env is missing, but the database volume exists. Restore the old .env: a new one would have the wrong passwords and APP_KEY.'
    fi
    info 'Creating .env with a new APP_KEY and new passwords'
    (
        umask 077
        cp .env.docker.example .env.new
        sed -i \
            -e "s|^APP_KEY=.*|APP_KEY=base64:$(openssl rand -base64 32)|" \
            -e "s|^APP_URL=.*|APP_URL=${app_url%/}|" \
            -e "s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" \
            -e "s|^REDIS_PASSWORD=.*|REDIS_PASSWORD=$(openssl rand -hex 24)|" \
            .env.new
        chmod 600 .env.new
        mv .env.new .env
    )
}

# An existing .env is never rewritten, because it holds the APP_KEY. The exceptions are the
# port and the image, when the caller asks for them.
apply_overrides() {
    if [[ -n $public_port ]]; then
        set_env_value PUBLIC_PORT "$public_port"
    fi
    if [[ -n $app_image ]]; then
        set_env_value APP_IMAGE "$app_image"
    fi
}

require_certs() {
    [[ -r certs/origin.pem && -r certs/origin.key ]] \
        || die 'certs/origin.pem and certs/origin.key are missing. Upload the Cloudflare Origin Certificate once with: ./deploy.sh cert <origin.pem> <origin.key>'
}

rotate() {
    local pattern=$1
    # The names hold only letters, digits, dots and dashes.
    # shellcheck disable=SC2012,SC2086
    ls -1t $pattern 2>/dev/null | tail -n +"$((KEEP + 1))" | xargs -r rm --
}

# pg_dump ends every complete dump with this line. grep reads to the end on purpose: with -q it
# would stop early, and pipefail would report the broken pipe as a bad dump.
dump_is_complete() {
    gzip -t "$1" 2>/dev/null && gunzip -c "$1" | grep -c '^-- PostgreSQL database dump complete' >/dev/null
}

# Safe while the portal is running: pg_dump reads one consistent snapshot without blocking writes.
# The database goes first, so every PDF it mentions is in the files archive.
backup() {
    local label=$1 stamp db files
    app_running || die 'the app container is not running, nothing to back up (start the stack first)'
    # Dumps hold customer data and password hashes: only this user may read them.
    umask 077
    mkdir -p backups
    stamp=$(date +%Y%m%d-%H%M%S)
    db="backups/db-$stamp-$label.sql.gz"
    files="backups/files-$stamp-$label.tar.gz"

    # Written under another name first, so a half-finished file never looks like a backup.
    # The variables belong to the shell in the container.
    # shellcheck disable=SC2016
    if ! "${COMPOSE[@]}" exec -T postgres sh -c \
        'exec pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --format=plain --clean --if-exists --no-owner --no-privileges' \
        </dev/null | gzip >backups/.partial || ! dump_is_complete backups/.partial; then
        rm -f backups/.partial
        die 'the database backup failed'
    fi
    if ! gunzip -c backups/.partial | grep -c '^CREATE TABLE' >/dev/null; then
        info 'Warning: the dump contains no tables (empty database?)'
    fi
    mv backups/.partial "$db"
    info "Database backup: $db"

    if ! "${COMPOSE[@]}" exec -T app tar -czf - -C /var/www/html/storage/app private public \
        </dev/null >backups/.partial || ! gzip -t backups/.partial; then
        rm -f backups/.partial
        die 'the files backup failed'
    fi
    mv backups/.partial "$files"
    info "Files backup: $files"

    rotate 'backups/db-*.sql.gz'
    rotate 'backups/files-*.tar.gz'
}

# One transaction: either the whole dump is in, or the current data stays. The schema is dropped
# first, because tables a newer release added are not in the dump and could block its DROPs.
restore_database() {
    # shellcheck disable=SC2016
    {
        printf 'DROP SCHEMA public CASCADE;\nCREATE SCHEMA public AUTHORIZATION pg_database_owner;\nGRANT USAGE ON SCHEMA public TO PUBLIC;\n'
        gunzip -c "$1"
    } | "${COMPOSE[@]}" exec -T postgres sh -c \
        'exec psql --quiet --single-transaction -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"' >/dev/null || return 1

    # Queued jobs, sessions and cached values point to IDs of the data that was just replaced.
    "${COMPOSE[@]}" exec -T redis redis-cli FLUSHALL </dev/null >/dev/null \
        || info 'Warning: could not empty Redis. Old sessions and queued jobs may point to the wrong records.'
}

# Unpacks next to the current files and swaps at the end, so a bad archive changes nothing.
restore_files() {
    # shellcheck disable=SC2016
    "${COMPOSE[@]}" run --rm -T --no-deps --entrypoint sh app -c '
        set -e
        cd /var/www/html/storage/app
        rm -rf .restore
        mkdir .restore
        trap "rm -rf .restore" EXIT
        tar -xzf - -C .restore
        for directory in private public; do
            [ -d ".restore/$directory" ] || continue
            rm -rf "$directory"
            mv ".restore/$directory" "$directory"
        done
    ' <"$1"
}

restore() {
    local file=$restore_file ok=1
    [[ $file =~ ^backups/(db-[A-Za-z0-9._-]+\.sql\.gz|files-[A-Za-z0-9._-]+\.tar\.gz)$ ]] || die "not a backup file: $file"
    [[ -r $file ]] || die "no such file: $file"
    if [[ $file == *.sql.gz ]]; then
        dump_is_complete "$file" || die "$file is damaged or incomplete, nothing was changed"
    else
        gzip -t "$file" || die "$file is damaged, nothing was changed"
    fi

    if app_running; then
        info 'Backing up the current data first'
        # Rotation could delete the very file that is being restored.
        KEEP=$((KEEP + 1000)) backup pre-restore
    else
        info 'Warning: the app is not running, so the current data is not backed up first'
    fi

    info 'Stopping the portal (running jobs may finish)'
    "${COMPOSE[@]}" stop proxy scheduler worker app
    "${COMPOSE[@]}" up -d --wait postgres redis

    info "Restoring $file"
    if [[ $file == *.sql.gz ]]; then
        restore_database "$file" || ok=0
    else
        restore_files "$file" || ok=0
    fi

    info 'Starting the stack'
    "${COMPOSE[@]}" up -d --wait --no-build || die 'the stack did not become healthy, see: ./deploy.sh logs'
    ((ok)) || die 'the restore failed. The portal runs again with the data it had before.'
    info 'Restored'
}

dump_diagnostics() {
    "${COMPOSE[@]}" ps || true
    "${COMPOSE[@]}" logs --tail=100 || true
}

# Gets the image ready while the old version is still serving visitors.
prepare_image() {
    if [[ $image_source == registry ]]; then
        info "Pulling $APP_IMAGE:$APP_TAG"
        docker pull --quiet "$APP_IMAGE:$APP_TAG" >/dev/null \
            || die "cannot pull $APP_IMAGE:$APP_TAG. Has CI pushed it yet (it only pushes main)? Is the package public, or did you run 'docker login ghcr.io'? To build on the server instead: remote-deploy.sh deploy --build"
    else
        info 'Building the image on the server (APP_IMAGE is not set, or --build was given)'
        "${COMPOSE[@]}" build --pull app
    fi
}

# Keeps the current image and the two before it for a quick rollback. Other apps share this
# Docker host, so only images of this project are removed.
prune_images() {
    docker image prune --force --filter 'label=org.opencontainers.image.title=Meridian B2B' >/dev/null
    [[ $image_source == registry ]] || return 0
    docker image ls "$APP_IMAGE" --format '{{.Tag}}' \
        | { grep -vxF -e "$APP_TAG" -e '<none>' || true; } \
        | tail -n +3 \
        | xargs -r -I{} docker image rm "$APP_IMAGE:{}" >/dev/null 2>&1 || true
}

# The real proof that the public path works: TLS on the proxy answering /up.
smoke_test() {
    local port code
    port=$(env_value PUBLIC_PORT)
    port=${port:-8444}
    command -v curl >/dev/null 2>&1 || die 'the stack is up, but curl is missing, so the HTTPS check could not run'
    code=$(curl -ksS -o /dev/null -w '%{http_code}' --max-time 15 "https://127.0.0.1:${port}/up" || true)
    [[ $code == 200 ]] || die "the proxy did not answer /up with 200 on port ${port} (got: ${code:-no response})"
    info "HTTPS check passed on port ${port}"
}

deploy() {
    require_certs
    ensure_env
    apply_overrides
    choose_image
    prepare_image

    if app_running; then
        info 'Backing up the data before touching anything'
        backup pre-deploy
    else
        info 'No running stack, skipping the pre-deploy backup'
    fi

    # Migrations run in the entrypoint of the app container, so --wait only returns once they
    # have finished. The worker and scheduler start after it.
    info 'Starting the stack'
    if ! "${COMPOSE[@]}" up -d --wait --remove-orphans --no-build; then
        dump_diagnostics
        die 'the stack did not become healthy (see above). The last backup is in backups/. Roll back with APP_TAG=<earlier commit> bash docker/remote-deploy.sh deploy'
    fi
    # Compose does not notice a new Caddyfile or certificate, because only the content changed.
    "${COMPOSE[@]}" up -d --wait --no-build --no-deps --force-recreate proxy

    "${COMPOSE[@]}" ps
    smoke_test
    prune_images
    info "Running $APP_IMAGE:$APP_TAG"
}

require_docker
case $mode in
    deploy)
        take_lock
        deploy
        ;;
    backup)
        take_lock
        keep_installed_image
        backup manual
        ;;
    restore)
        take_lock
        keep_installed_image
        restore
        ;;
    status) "${COMPOSE[@]}" ps ;;
    logs) "${COMPOSE[@]}" logs -f --tail=100 ;;
    *) die "unknown mode: $mode" ;;
esac

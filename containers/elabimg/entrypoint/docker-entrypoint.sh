#!/bin/bash
#
# @author Nicolas CARPi <nico-git@deltablot.email>
# @copyright 2020 Nicolas CARPi
# @see https://www.elabftw.net Official website
# @license AGPL-3.0
# @package elabftw/elabimg
#
# This script is called by the oneshot service "init"
# It will get config from env and adjust configuration files and system accordingly
set -e

isTrue() {
    case "${1:-}" in
        [Tt][Rr][Uu][Ee]|[Yy][Ee][Ss]|[Oo][Nn]|1) return 0 ;;
        *) return 1 ;;
    esac
}

normalizeBool() {
    if isTrue "${1:-}"; then
        printf '%s' true
    else
        printf '%s' false
    fi
}

getEnv() {
    tls_cert_path="${TLS_CERT_PATH:-}"
    tls_key_path="${TLS_KEY_PATH:-}"
    generate_tls_cert="${GENERATE_TLS_CERT:-false}"
    custom_connect_src=${CUSTOM_CONNECT_SRC:-}
    db_host=${DB_HOST:-localhost}
    db_port=${DB_PORT:-3306}
    db_name=${DB_NAME:-elabftw}
    db_user=${DB_USER:-elabftw}
    db_query_profiling="${DB_QUERY_PROFILING:-false}"
    db_query_log_min_ms="${DB_QUERY_LOG_MIN_MS:-500}"
    # Note: no default value here
    db_password=${DB_PASSWORD:-}
    db_cert_path=${DB_CERT_PATH:-}
    site_url=${SITE_URL:-https://localhost}
    # remove trailing slash for site_url
    site_url=$(echo "${site_url}" | sed 's:/$::')
    disable_https=${DISABLE_HTTPS:-false}
    secret_key=${SECRET_KEY:-}
    max_php_memory=${MAX_PHP_MEMORY:-2G}
    max_upload_size=${MAX_UPLOAD_SIZE:-100M}
    max_upload_time=${MAX_UPLOAD_TIME:-900000}
    # CIS benchmark nginx 2.0.0 2.4.3
    keepalive_timeout=${KEEPALIVE_TIMEOUT:-10s}
    php_timezone=${PHP_TIMEZONE:-Europe/Paris}
    set_real_ip=${SET_REAL_IP:-false}
    set_real_ip_from=${SET_REAL_IP_FROM:-192.168.31.48}
    php_max_children=${PHP_MAX_CHILDREN:-50}
    php_max_execution_time=${PHP_MAX_EXECUTION_TIME:-120}
    use_redis=${USE_REDIS:-false}
    redis_host=${REDIS_HOST:-redis}
    redis_port=${REDIS_PORT:-6379}
    redis_username=${REDIS_USERNAME:-}
    redis_password=${REDIS_PASSWORD:-}
    # value for nginx's worker_processes setting
    nginx_work_proc=${NGINX_WORK_PROC:-auto}
    dev_mode=${DEV_MODE:-false}
    demo_mode=${DEMO_MODE:-false}
    webhook_allowed_private_targets=${WEBHOOK_ALLOWED_PRIVATE_TARGETS:-}
    maintenance_mode=${MAINTENANCE_MODE:-false}
    auto_db_init=${AUTO_DB_INIT:-false}
    auto_db_update=${AUTO_DB_UPDATE:-false}
    # max number of seconds to wait for the database to accept queries before running db:install or db:update
    db_wait_timeout=${DB_WAIT_TIMEOUT:-120}
    aws_ak=${ELAB_AWS_ACCESS_KEY:-}
    aws_sk=${ELAB_AWS_SECRET_KEY:-}
    ldap_tls_reqcert=${LDAP_TLS_REQCERT:-false}
    allow_origin=${ALLOW_ORIGIN:-}
    allow_methods=${ALLOW_METHODS:-}
    allow_headers=${ALLOW_HEADERS:-}
    status_password=${STATUS_PASSWORD:-}
    use_fingerprinter=${USE_FINGERPRINTER:-false}
    fingerprinter_use_proxy=${FINGERPRINTER_USE_PROXY:-false}
    fingerprinter_url=${FINGERPRINTER_URL:-https://example.com:8000/}
    use_opencloning=${USE_OPENCLONING:-false}
    opencloning_url=${OPENCLONING_URL:-https://opencloning.elabftw.net/}
    use_persistent_mysql_conn=${USE_PERSISTENT_MYSQL_CONN:-false}
    pubchem_pug_url=${PUBCHEM_PUG_URL:-https://pubchem.ncbi.nlm.nih.gov/rest/pug}
    pubchem_pug_view_url=${PUBCHEM_PUG_VIEW_URL:-https://pubchem.ncbi.nlm.nih.gov/rest/pug_view/data}
}

checkSiteUrl() {
    if [ "${site_url}" == "https://localhost" ]; then
        echo "docker-entrypoint.sh: notice: SITE_URL variable is set to default value. Make sure to configure this environment variable correctly." >&2
    fi
}

copyConf() {
    mkdir -pv /run/php
    f="/run/php/elabpool.conf"
    cp -v /etc/php84/php-fpm.d/elabpool.conf.tpl "$f"
    chmod -v 600 "$f"

    mkdir -pv /run/nginx/conf.d
    n="/run/nginx/nginx.conf"
    cp -v /etc/nginx/nginx.conf.tpl "$n"
    cp -v /etc/nginx/conf.d/*.conf /run/nginx/conf.d/
    chmod -v 600 "$n"
}

escape_sed_repl() {
    # Escape backslashes, the / delimiter, and & in replacement values.
    printf '%s' "$1" | sed -e 's/[\\/&]/\\&/g'
}

nginxConf() {
    mkdir -pv /run/nginx/conf.d
    cp -v /etc/nginx/common.conf.tpl /run/nginx/common.conf
    cp -v /etc/nginx/cors.conf /run/nginx/cors.conf
    conf="/run/nginx/conf.d"
    server_conf="${conf}/server.conf"

    # HTTP
    if isTrue "$disable_https"; then
        cp -v /etc/nginx/http.conf "$server_conf"
    else
        cp -v /etc/nginx/https.conf "$server_conf"

        if isTrue "$generate_tls_cert"; then
            generateTlsCert
            tls_cert_path="/run/nginx/certs/server.pem"
            tls_key_path="/run/nginx/certs/server-key.pem"
        fi

        if [ -z "${tls_cert_path:-}" ] || [ -z "${tls_key_path:-}" ]; then
            echo 'TLS_CERT_PATH and TLS_KEY_PATH must be set when HTTPS is enabled.' >&2
            exit 1
        fi

        if [ ! -r "$tls_cert_path" ]; then
            echo "Certificate is not readable: $tls_cert_path" >&2
            exit 1
        fi

        if [ ! -r "$tls_key_path" ]; then
            echo "Private key is not readable: $tls_key_path" >&2
            exit 1
        fi


        sed -i \
            -e "s/%TLS_CERT_PATH%/$(escape_sed_repl "${tls_cert_path}")/" \
            -e "s/%TLS_KEY_PATH%/$(escape_sed_repl "${tls_key_path}")/" \
            "$server_conf"
    fi

    # for maintenance mode we replace common.conf with maintenance.conf
    if isTrue "$maintenance_mode"; then
        ln -fs /etc/nginx/maintenance.conf /run/nginx/common.conf
    fi

    # set the list of php files that can be processed by php-fpm
    php_files_nginx_allowlist=$(find /elabftw/web -type f -name '*.php' | sed 's:/elabftw/web/::' | tr '\n' '|' | sed 's/|$//')
    sed -i -e "s/%PHP_FILES_NGINX_ALLOWLIST%/$(escape_sed_repl "${php_files_nginx_allowlist}")/" /run/nginx/common.conf

    # adjust keepalive_timeout
    sed -i -e "s/%KEEPALIVE_TIMEOUT%/$(escape_sed_repl "${keepalive_timeout}")/" /run/nginx/nginx.conf

    # adjust client_max_body_size
    sed -i -e "s/%CLIENT_MAX_BODY_SIZE%/$(escape_sed_repl "${max_upload_size}")/" /run/nginx/nginx.conf

    # ADJUST PLUGINS
    if [ "$opencloning_url" != "false" ] && [ -n "$opencloning_url" ] && isTrue "$use_opencloning"; then
        cp -v /etc/nginx/opencloning.conf.tpl /run/nginx/opencloning.conf
        # remove the trailing / if it exists, or it doesn't work
        oc_url=${opencloning_url%/}
        sed -i -e "s|^#\s*include /etc/nginx/opencloning.conf|include /etc/nginx/opencloning.conf|" /run/nginx/common.conf
        sed -i -e "s/%OPENCLONING_URL%/$(escape_sed_repl "${oc_url}")/" /run/nginx/opencloning.conf
    fi

    # SET REAL IP CONFIG
    if isTrue "$set_real_ip"; then
        # read the IP addresses from env
        IFS=', ' read -r -a ip_arr <<< "${set_real_ip_from}"
        conf_string=""
        for element in "${ip_arr[@]}"
        do
            conf_string+="set_real_ip_from ${element};"
        done
        sed -i -e "s/#%REAL_IP_CONF%/$(escape_sed_repl "${conf_string}")/" /run/nginx/common.conf
        # enable real_ip_header config
        sed -i -e "s/#real_ip_header X-Forwarded-For;/real_ip_header X-Forwarded-For;/" /run/nginx/common.conf
        sed -i -e "s/#real_ip_recursive on;/real_ip_recursive on;/" /run/nginx/common.conf
    fi

    # SET WORKER PROCESSES (default is auto)
    sed -i -e "s/%WORKER_PROCESSES%/$(escape_sed_repl "${nginx_work_proc}")/" /run/nginx/nginx.conf

    # DEV MODE
    # we don't want to serve brotli compressed assets in dev (or we would need to recompress them after every change!)
    if isTrue "$dev_mode"; then
        rm -f /run/nginx/conf.d/brotli.conf
    fi
    sed -i -e "s/%CUSTOM_CONNECT_SRC%/$(escape_sed_repl "${custom_connect_src}")/" /run/nginx/common.conf
    # put a random short string as the server header to prevent fingerprinting
    random=$(openssl rand -hex 2)
    if (( 16#${random:0:2} % 64 == 0 )); then
        server_header='<3'
    else
        server_header=${random:0:3}
    fi
    sed -i -e "s/%SERVER_HEADER%/$(escape_sed_repl "${server_header}")/" /run/nginx/common.conf

    ########
    # CORS #
    ########
    acao_header=""
    acac_header=""
    aceh_header=""
    acam_header=""
    acah_header=""
    # add Access-Control-Allow-Origin header if enabled
    if [ -n "$allow_origin" ]; then
        if [ "$allow_origin" = "*" ]; then
            echo "----------- ERROR -----------" >&2
            echo "ALLOW_ORIGIN must be an explicit origin when credentials are enabled: do not use '*'!" >&2
            echo "----------- ERROR -----------" >&2
            exit 1
        fi
        acao_header="more_set_headers 'Access-Control-Allow-Origin: ${allow_origin}';"
        acac_header="more_set_headers 'Access-Control-Allow-Credentials: true';"
        aceh_header="more_set_headers 'Access-Control-Expose-Headers: Location, Content-Encoding, Content-Disposition, Cache-Control';"
        # add Access-Control-Allow-Methods header if enabled
        if [ -n "$allow_methods" ]; then
            acam_header="more_set_headers 'Access-Control-Allow-Methods: ${allow_methods}';"
        fi
        # add Access-Control-Allow-Headers header if enabled
        if [ -n "$allow_headers" ]; then
            acah_header="more_set_headers 'Access-Control-Allow-Headers: ${allow_headers}';"
        fi
    fi
    sed -i -e "s/%ACAO_HEADER%/$(escape_sed_repl "${acao_header}")/" /run/nginx/cors.conf
    sed -i -e "s/%ACAC_HEADER%/$(escape_sed_repl "${acac_header}")/" /run/nginx/cors.conf
    sed -i -e "s/%ACEH_HEADER%/$(escape_sed_repl "${aceh_header}")/" /run/nginx/cors.conf
    sed -i -e "s/%ACAM_HEADER%/$(escape_sed_repl "${acam_header}")/" /run/nginx/cors.conf
    sed -i -e "s/%ACAH_HEADER%/$(escape_sed_repl "${acah_header}")/" /run/nginx/cors.conf

    # create a password file for /php-status endpoint
    if [ -z "$status_password" ]; then
        # if no password is provided, instead of hardcoding a default password, we generate one
        status_password=$(openssl rand -hex 16)
    fi
    # instead of installing htpasswd, use openssl that is already here
    # SHA-512 crypt, which nginx checks with crypt(3); pass the password on stdin so it does not appear in the process list
    printf "elabftw:%s\n" "$(printf '%s\n' "$status_password" | openssl passwd -6 -stdin)" > /run/nginx/passwords
    chmod 400 /run/nginx/passwords
}

# PHP-FPM CONFIG
phpfpmConf() {
    f="/run/php/elabpool.conf"
    # create a PSK for invoker
    INVOKER_PSK=$(openssl rand -base64 42)
    # allow php to read it
    sed -i -e "s/^env\[INVOKER_PSK\] = .*/env[INVOKER_PSK] = $(escape_sed_repl "${INVOKER_PSK}")/" $f
    # expose it to services started through with-contenv
    printf '%s' "$INVOKER_PSK" > /run/s6/container_environment/INVOKER_PSK
    chmod 600 /run/s6/container_environment/INVOKER_PSK
    # increase max number of simultaneous requests
    sed -i -e "s/%PHP_MAX_CHILDREN%/$(escape_sed_repl "${php_max_children}")/" $f
    # allow using more memory for php-fpm
    sed -i -e "s/%PHP_MAX_MEMORY%/$(escape_sed_repl "${max_php_memory}")/" $f
    # external services, we want to easily know from php app if they are available
    sed -i -e "s/%USE_OPENCLONING%/$(normalizeBool "${use_opencloning}")/" $f
    # persistent mysql connection setting
    sed -i -e "s/%USE_PERSISTENT_MYSQL_CONN%/$(normalizeBool "${use_persistent_mysql_conn}")/" $f
    sed -i -e "s/%DEV_MODE%/$(normalizeBool "${dev_mode}")/" "$f"
    sed -i -e "s/%DEMO_MODE%/$(normalizeBool "${demo_mode}")/" $f
    # private hosts and ranges webhooks are allowed to reach
    if [ -n "$webhook_allowed_private_targets" ]; then
        sed -i -e "s/%WEBHOOK_ALLOWED_PRIVATE_TARGETS%/$(escape_sed_repl "${webhook_allowed_private_targets}")/" $f
    else
        # php-fpm refuses to start on an empty env value, so remove the line if not in use
        sed -i -e "/%WEBHOOK_ALLOWED_PRIVATE_TARGETS%/d" $f
    fi
    # pubchem urls
    sed -i -e "s/%PUBCHEM_PUG_URL%/$(escape_sed_repl "${pubchem_pug_url}")/" $f
    sed -i -e "s/%PUBCHEM_PUG_VIEW_URL%/$(escape_sed_repl "${pubchem_pug_view_url}")/" $f
}

# useful for CI or tests
generateTlsCert() {
    cert_dir="/run/nginx/certs"
    mkdir -pv "$cert_dir"

    # here we generate a random CN because of this bug:
    # https://bugzilla.redhat.com/show_bug.cgi?id=1204670
    # https://bugzilla.mozilla.org/show_bug.cgi?id=1056341
    # this way there is no more hangs
    if [ ! -f "$cert_dir/server.pem" ]; then
        randcn=$(openssl rand -hex 6)
        openssl req \
            -new \
            -newkey rsa:4096 \
            -days 9999 \
            -nodes \
            -x509 \
            -subj "/C=FR/ST=France/L=Paris/O=elabftw/CN=$randcn" \
            -keyout "$cert_dir/server-key.pem" \
            -out "$cert_dir/server.pem"
    fi
}

getRedisUri() {
    username=""
    password=""
    # Leave sed escaping to the caller.
    query_link="&"
    if [ -n "$redis_username" ]; then
        username="?auth[user]=${redis_username}"
    fi
    if [ -n "$redis_password" ]; then
        if [ -z "$redis_username" ]; then
            query_link="?"
        fi
        password="${query_link}auth[pass]=${redis_password}"
    fi
    # add a set of quotes or the = sign will pose problem in php.ini
    printf "\"tcp://%s:%d%s%s\"" "$redis_host" "$redis_port" "$username" "$password"
}

# PHP CONFIG
phpConf() {
    src="/etc/php84/php.ini.tpl"
    f="/run/php/php.ini"
    cp -v $src $f
    # allow using more memory for php
    sed -i -e "s/%PHP_MEMORY_LIMIT%/$(escape_sed_repl "${max_php_memory}")/" $f
    # change upload_max_filesize and post_max_size
    sed -i -e "s/%PHP_MAX_UPLOAD_SIZE%/$(escape_sed_repl "${max_upload_size}")/" $f

    # PHP SESSIONS
    # default values for sessions (with files)
    sess_save_handler="files"
    sess_save_path="/run/elabftw/sessions"
    # if we use redis then sessions are handled differently
    if isTrue "$use_redis"; then
        sess_save_handler="redis"
        sess_save_path=$(getRedisUri)
    else
        # create the custom session dir
        mkdir -p "$sess_save_path"
        chmod 700 "$sess_save_path"
    fi
    # now set the values
    sed -i -e "s/%SESSION_SAVE_HANDLER%/$(escape_sed_repl "${sess_save_handler}")/" $f
    sed -i -e "s/%SESSION_SAVE_PATH%/$(escape_sed_repl "${sess_save_path}")/" $f

    # config for timezone
    sed -i -e "s/%TIMEZONE%/$(escape_sed_repl "${php_timezone}")/" $f
    # allow longer requests execution time
    sed -i -e "s/%PHP_MAX_EXECUTION_TIME%/$(escape_sed_repl "${php_max_execution_time}")/" $f

    # production open_basedir conf value
    # /etc/ssl/cert.pem is for openssl and timestamp related functions
    # for /run/s6-rc... see elabftw/elabftw#5249
    open_basedir="/.dockerenv:/elabftw/:/var/lib/elabftw/:/var/cache/elabftw/php:/run/elabftw:/var/cache/elabftw/nginx:/etc/ssl/cert.pem:/run/s6-rc/servicedirs/s6rc-oneshot-runner"
    # DEV MODE
    if isTrue "$dev_mode"; then
        # we don't want to use opcache as we want our changes to be immediately visible
        sed -i -e "s/opcache\.enable=1/opcache\.enable=0/" $f
        # completely remove open_basedir in dev because it's a pita with phpstan for instance
        open_basedir=""
        # rector needs tmpfile, so allow it in dev mode
        sed -i -e "s/tmpfile, //" $f
    fi
    # now set value for open_basedir
    sed -i -e "s/%OPEN_BASEDIR%/$(escape_sed_repl "${open_basedir}")/" $f
}

elabftwConf() {
    rm -rf /var/cache/elabftw/php/* /var/cache/elabftw/nginx/*
    mkdir -p /run/elabftw /var/cache/elabftw/nginx/client_body /var/cache/elabftw/nginx/fastcgi /var/cache/elabftw/nginx/proxy /var/cache/elabftw/php/tmp /var/cache/elabftw/php/cache/elab /var/cache/elabftw/php/cache/mpdf /var/cache/elabftw/php/cache/twig /var/cache/elabftw/php/cache/purifier/CSS /var/cache/elabftw/php/cache/purifier/HTML /var/cache/elabftw/php/cache/purifier/URI
}

ldapConf() {
    mkdir -p /run/openldap
    f="/run/openldap/ldap.conf"
    cp -v /etc/openldap/ldap.conf.tpl "$f"
    if [ "$ldap_tls_reqcert" != false ]; then
        # remove a possibly existing line or it will append every time container is restarted
        sed -i -e '/^TLS_REQCERT/d' "$f"
        echo "TLS_REQCERT ${ldap_tls_reqcert}" >> "$f"
    fi
}

populatePhpEnv() {

    f="/run/php/elabpool.conf"
    sed -i -e "s/%DB_HOST%/$(escape_sed_repl "${db_host}")/" $f
    sed -i -e "s/%DB_PORT%/$(escape_sed_repl "${db_port}")/" $f
    sed -i -e "s/%DB_NAME%/$(escape_sed_repl "${db_name}")/" $f
    sed -i -e "s/%DB_USER%/$(escape_sed_repl "${db_user}")/" $f
    sed -i -e "s/%DB_PASSWORD%/$(escape_sed_repl "${db_password}")/" $f
    # don't add empty stuff
    if [ -n "$db_cert_path" ]; then
        sed -i -e "s/%DB_CERT_PATH%/$(escape_sed_repl "${db_cert_path}")/" $f
    else
        # remove this if not in use
        sed -i -e "/%DB_CERT_PATH%/d" $f
    fi
    sed -i -e "s/%SECRET_KEY%/$(escape_sed_repl "${secret_key}")/" $f
    sed -i -e "s/%MAX_UPLOAD_SIZE%/$(escape_sed_repl "${max_upload_size}")/" $f
    sed -i -e "s/%MAX_UPLOAD_TIME%/$(escape_sed_repl "${max_upload_time}")/" $f
    sed -i -e "s/%SITE_URL%/$(escape_sed_repl "${site_url}")/" $f
    # assume that if ak is set, then sk is too
    if [ -n "$aws_ak" ]; then
        sed -i -e "s/%ELAB_AWS_ACCESS_KEY%/$(escape_sed_repl "${aws_ak}")/" $f
        sed -i -e "s/%ELAB_AWS_SECRET_KEY%/$(escape_sed_repl "${aws_sk}")/" $f
    else
        sed -i -e "/%ELAB_AWS_ACCESS_KEY%/d" $f
        sed -i -e "/%ELAB_AWS_SECRET_KEY%/d" $f
    fi

    sed -i -e "s/%DB_QUERY_PROFILING%/$(escape_sed_repl "${db_query_profiling}")/" $f
    sed -i -e "s/%DB_QUERY_LOG_MIN_MS%/$(escape_sed_repl "${db_query_log_min_ms}")/" $f

}

# display a friendly message with running versions
startupMessage() {
    nginx_version=$(/usr/sbin/nginx -v 2>&1)
    http_mode=$(isTrue "$disable_https" && echo "HTTP" || echo "HTTPS")
    say "info: eLabFTW version: ${ELABFTW_VERSION}"
    say "info: ${nginx_version}"
    say "info: runtime configuration successfully finished"
    say "info: starting server listening internally on port 8080 in ${http_mode}"
}

# Wait for the database to accept authenticated queries
# This avoids a race condition on docker daemon restart where depends_on is not honored
# and the web container starts before mysql is ready: https://github.com/elabftw/elabftw/issues/7467
waitForDb() {
    # only wait once
    if [ "${db_ready:-false}" = true ]; then
        return 0
    fi
    # validate the timeout value
    if ! [[ "$db_wait_timeout" =~ ^[0-9]+$ ]]; then
        say "warning: invalid DB_WAIT_TIMEOUT value: ${db_wait_timeout}, using 120"
        db_wait_timeout=120
    fi
    local start elapsed output rc
    start=$(date +%s)
    say "info: waiting for database at ${db_host}:${db_port} (timeout: ${db_wait_timeout}s)"
    while true; do
        # bin/console connects and queries the config table before doing anything else
        # so it exits with the same codes chronos relies on (from sysexits.h):
        # 75: cannot connect, retry; 69: connected but structure not installed, the database is up
        # a hanging connection is stopped by timeout: coreutils exits with 124, but busybox (alpine) lets
        # the command die from SIGTERM so the shell sees 143
        rc=0
        output=$(timeout 10 /elabftw/bin/console list 2>&1) || rc=$?
        case "$rc" in
            0|69)
                break
                ;;
            75|124|143)
                ;;
            *)
                say "error: unexpected exit code ${rc} while checking the database, continuing anyway. Output: ${output}"
                return 0
                ;;
        esac
        elapsed=$(( $(date +%s) - start ))
        if [ "$elapsed" -ge "$db_wait_timeout" ]; then
            say "error: database at ${db_host}:${db_port} still not ready after ${elapsed}s, continuing anyway. Last output: ${output:-timeout}"
            return 0
        fi
        sleep 1
    done
    say "info: database is ready"
    db_ready=true
}

# Automatically initialize the database structure
dbInit() {
    if isTrue "$auto_db_init"; then
        waitForDb
        say "info: initializing database structure"
        /elabftw/bin/init db:install
    fi
}

# Automatically update the database schema
dbUpdate() {
    if isTrue "$auto_db_update"; then
        waitForDb
        say "info: updating database structure"
        # 69: the database is empty, there is nothing to update until it is installed
        /elabftw/bin/console db:update || [ "$?" -eq 69 ]
    fi
}

say() {
    echo "entrypoint: $1"
}

warnDeprecated() {
    local var_name

    for var_name in "$@"; do
        if [[ -v "$var_name" ]]; then
            say "Warning: environment variable $var_name is deprecated and will be ignored. Please remove it from your container configuration."
        fi
    done
}

# SCRIPT START
if [ "$(id -u)" -eq 0 ]; then
    echo "entrypoint: fatal: this image must run as a non-root user, set 'user: UID:GID' (see docker-compose example)" >&2
    printf '%s\n' 1 > /run/s6-linux-init-container-results/exitcode
    exit 1
fi
getEnv
checkSiteUrl
copyConf
nginxConf
phpfpmConf
phpConf
elabftwConf
ldapConf
populatePhpEnv
dbInit
dbUpdate
startupMessage
# add it at the end so it's maybe more visible
warnDeprecated \
    ELABFTW_USER \
    ELABFTW_GROUP \
    ELABFTW_USERID \
    ELABFTW_GROUPID \
    ENABLE_IPV6 \
    ENABLE_LETSENCRYPT \
    FINGERPRINTER_URL \
    FINGERPRINTER_USE_PROXY \
    INDIGO_URL \
    SERVER_NAME \
    SILENT_INIT \
    USE_FINGERPRINTER \
    USE_INDIGO

#!/bin/sh
# Creates the certificate authority and the server certificates of the backing services and renders
# the credential files they read. Safe to repeat. Runs as root in the `credentials` service (ADR 0033).
#
# The volume holds one directory per consumer, and each consumer mounts only its own (compose
# `subpath`): `public` (the authority's certificate, for the application and the collector) and one
# for each of database, rabbitmq, redis, elasticsearch and keycloak. No file permission has to keep a private
# key from the application, because the application never has it mounted. The authority's key is in
# a volume of its own that no service mounts.
set -eu

credentials=/run/credentials
authority=/run/credentials-ca
host=/opt/host

for name in DATABASE_ADMIN_PASSWORD DATABASE_PASSWORD DATABASE_MONITOR_PASSWORD KEYCLOAK_DATABASE_PASSWORD RABBITMQ_PASSWORD REDIS_PASSWORD ELASTICSEARCH_PASSWORD HOST_UID HOST_GID; do
    eval "value=\${$name:-}"
    [ -n "$value" ] || { echo "credentials: $name is empty; run this through make" >&2; exit 1; }
done

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT INT TERM

umask 022
mkdir -p "$authority"
chmod 0700 "$authority"

if [ ! -s "$authority/ca.key" ] || [ ! -s "$authority/ca.crt" ]; then
    echo 'credentials: creating the certificate authority'
    (
        umask 077
        openssl genpkey -algorithm EC -pkeyopt ec_paramgen_curve:P-256 -out "$authority/ca.key"
    )
    openssl req -new -x509 -key "$authority/ca.key" -sha256 -days 3650 -subj '/CN=CRM development authority' \
        -addext 'basicConstraints=critical,CA:TRUE,pathlen:0' -addext 'keyUsage=critical,keyCertSign,cRLSign' \
        -out "$authority/ca.crt"
    rm -f "$authority/ca.srl"
fi
chmod 0600 "$authority/ca.key"

if ! openssl x509 -in "$authority/ca.crt" -noout -checkend 2592000 > /dev/null; then
    echo 'credentials: the certificate authority expires within 30 days or has expired.' >&2
    echo 'credentials: stop the stack and remove the volumes credentials and credentials_ca (docker volume rm <project>_credentials <project>_credentials_ca), then run make up again.' >&2
    exit 1
fi

# Layout of an earlier version, whose certificates and keys sat in one directory that every service mounted.
rm -rf "$credentials/tls"

directory_of() {
    mkdir -p "$credentials/$1/tls"
    chown root:root "$credentials/$1" "$credentials/$1/tls"
    chmod 0755 "$credentials/$1" "$credentials/$1/tls"
}

place_authority() {
    cp "$authority/ca.crt" "$credentials/$1/tls/ca.crt"
    chmod 0644 "$credentials/$1/tls/ca.crt"
}

directory_of public
place_authority public
chmod 0755 "$credentials"

certificate_is_usable() {
    service=$1
    certificate=$credentials/$service/tls/$service.crt
    key=$credentials/$service/tls/$service.key
    [ -s "$certificate" ] && [ -s "$key" ] || return 1
    openssl x509 -in "$certificate" -noout -checkend 2592000 > /dev/null || return 1
    for name in "$service" localhost; do
        openssl x509 -in "$certificate" -noout -checkhost "$name" | grep -q 'does match' || return 1
    done
    openssl x509 -in "$certificate" -noout -checkip 127.0.0.1 | grep -q 'does match' || return 1
    openssl verify -CAfile "$authority/ca.crt" "$certificate" > /dev/null 2>&1 || return 1
    [ "$(openssl x509 -in "$certificate" -noout -pubkey)" = "$(openssl pkey -in "$key" -pubout)" ] || return 1
}

issue_certificate() {
    service=$1
    usage=$2
    group=$3
    directory_of "$service"
    place_authority "$service"
    tls=$credentials/$service/tls
    if ! certificate_is_usable "$service"; then
        echo "credentials: issuing the certificate of $service; make up recreates the service to use it"
        (
            umask 077
            openssl genpkey -algorithm EC -pkeyopt ec_paramgen_curve:P-256 -out "$work/$service.key"
        )
        openssl req -new -key "$work/$service.key" -subj "/CN=$service" -out "$work/$service.csr"
        printf 'subjectAltName=DNS:%s,DNS:localhost,IP:127.0.0.1\nextendedKeyUsage=%s\nbasicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature\n' \
            "$service" "$usage" > "$work/$service.ext"
        openssl x509 -req -in "$work/$service.csr" -CA "$authority/ca.crt" -CAkey "$authority/ca.key" \
            -CAcreateserial -CAserial "$authority/ca.srl" -sha256 -days 397 -extfile "$work/$service.ext" \
            -out "$work/$service.crt" 2> /dev/null
        cp "$work/$service.key" "$tls/$service.key"
        cp "$work/$service.crt" "$tls/$service.crt"
    fi
    chown "root:$group" "$tls/$service.key"
    chmod 0640 "$tls/$service.key"
    chmod 0644 "$tls/$service.crt"
}

render() {
    file=$1
    group=$2
    chown "root:$group" "$file"
    chmod 0640 "$file"
}

# The group of the user each image runs its service as; Elasticsearch's user is in group 0.
issue_certificate database serverAuth 70
issue_certificate rabbitmq serverAuth 101
issue_certificate redis serverAuth 1000
issue_certificate elasticsearch serverAuth,clientAuth 0
# Keycloak's user is in group 0 as well.
issue_certificate keycloak serverAuth 0

# The image reads the superuser's password from a file, and the init script the other roles' passwords.
for role in admin app monitor keycloak; do
    case $role in
        admin) password=$DATABASE_ADMIN_PASSWORD ;;
        app) password=$DATABASE_PASSWORD ;;
        monitor) password=$DATABASE_MONITOR_PASSWORD ;;
        keycloak) password=$KEYCLOAK_DATABASE_PASSWORD ;;
    esac
    printf '%s' "$password" > "$credentials/database/${role}_password"
    render "$credentials/database/${role}_password" 70
done

# RabbitMQ stores base64(salt || SHA-256(salt || password)) for rabbit_password_hashing_sha256. The salt
# derives from the password, so that the file is the same on every run and `make up` leaves the broker
# alone until the password changes.
printf 'rabbitmq-salt:%s' "$RABBITMQ_PASSWORD" | openssl dgst -sha256 -binary | head -c 4 > "$work/salt"
{ cat "$work/salt"; printf '%s' "$RABBITMQ_PASSWORD"; } | openssl dgst -sha256 -binary > "$work/digest"
rabbitmq_hash=$(cat "$work/salt" "$work/digest" | openssl base64 -A)
cat > "$credentials/rabbitmq/definitions.json" <<JSON
{
    "users": [
        {
            "name": "app",
            "password_hash": "$rabbitmq_hash",
            "hashing_algorithm": "rabbit_password_hashing_sha256",
            "tags": ["management"]
        }
    ],
    "vhosts": [
        {"name": "app"},
        {"name": "app_test"}
    ],
    "permissions": [
        {"user": "app", "vhost": "app", "configure": ".*", "write": ".*", "read": ".*"},
        {"user": "app", "vhost": "app_test", "configure": ".*", "write": ".*", "read": ".*"}
    ]
}
JSON
render "$credentials/rabbitmq/definitions.json" 101

redis_hash=$(printf '%s' "$REDIS_PASSWORD" | openssl dgst -sha256 -r | awk '{print $1}')
printf 'user default off\nuser app on #%s ~* resetchannels +@all -@dangerous +info\n' "$redis_hash" > "$credentials/redis/users.acl"
render "$credentials/redis/users.acl" 1000

# A service whose revision changes is recreated by `make up`: the label that carries it changes its
# configuration. The revision covers what the service reads, never the authority's key.
revision_of() {
    find "$credentials/$1" -type f | sort | xargs cat | openssl dgst -sha256 -r | awk '{print $1}'
}
{
    printf 'PUBLIC_REVISION=%s\n' "$(revision_of public)"
    printf 'DATABASE_REVISION=%s\n' "$(revision_of database)"
    printf 'RABBITMQ_REVISION=%s\n' "$(revision_of rabbitmq)"
    printf 'REDIS_REVISION=%s\n' "$(revision_of redis)"
    printf 'ELASTICSEARCH_REVISION=%s\n' "$(revision_of elasticsearch)"
    printf 'KEYCLOAK_REVISION=%s\n' "$(revision_of keycloak)"
} > "$host/revisions.env"
chown "$HOST_UID:$HOST_GID" "$host/revisions.env"
chmod 0600 "$host/revisions.env"

cp "$authority/ca.crt" "$host/ca.crt"
chown "$HOST_UID:$HOST_GID" "$host/ca.crt"
chmod 0644 "$host/ca.crt"

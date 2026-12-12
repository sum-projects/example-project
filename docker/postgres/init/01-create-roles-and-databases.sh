#!/bin/sh
set -eu

app_password=$(cat /run/credentials/app_password)
monitor_password=$(cat /run/credentials/monitor_password)

# The passwords are hexadecimal, so they need no quoting, and they reach psql on its standard input only.
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<SQL
CREATE ROLE app LOGIN PASSWORD '$app_password' NOSUPERUSER NOCREATEDB NOCREATEROLE;
CREATE ROLE monitor LOGIN PASSWORD '$monitor_password' NOSUPERUSER NOCREATEDB NOCREATEROLE;
GRANT pg_monitor TO monitor;
ALTER DATABASE "$POSTGRES_DB" OWNER TO app;
CREATE DATABASE "${POSTGRES_DB}_test" OWNER app;
REVOKE CONNECT ON DATABASE "$POSTGRES_DB" FROM PUBLIC;
REVOKE CONNECT ON DATABASE "${POSTGRES_DB}_test" FROM PUBLIC;
GRANT CONNECT ON DATABASE "$POSTGRES_DB" TO monitor;
SQL

#!/bin/sh
# Runs one time, when the first database is made: a door only for the copy.
set -e
psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" -v word="$COPY_PASSWORD" <<'SQL'
CREATE ROLE copy WITH REPLICATION LOGIN PASSWORD :'word';
SELECT pg_create_physical_replication_slot('one');
SQL
echo "host replication copy all scram-sha-256" >> "$PGDATA/pg_hba.conf"

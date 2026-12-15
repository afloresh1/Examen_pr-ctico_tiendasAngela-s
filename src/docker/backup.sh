#!/bin/sh
set -eu
cd /backups
while true; do
  name="angela-$(date -u +%Y%m%dT%H%M%SZ).sql"
  if mysqldump --host=db --user="$MYSQL_USER" --single-transaction --no-tablespaces --set-gtid-purged=OFF "$MYSQL_DATABASE" > ".$name.tmp"; then
    mv ".$name.tmp" "$name"
    find . -maxdepth 1 -type f -name 'angela-*.sql' -mtime "+${BACKUP_RETENTION:-14}" -delete
    echo "Respaldo guardado: $name"
    sleep "${BACKUP_INTERVAL:-43200}"
  else
    rm -f ".$name.tmp"
    echo 'El respaldo falló. Próximo intento en cinco minutos.' >&2
    sleep 300
  fi
done

#!/usr/bin/env bash
set -euo pipefail

export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/snap/bin"

BUCKET_NAME="${GCS_BUCKET:-thriftzone-backup}"
PROJECT_DIR="/home/github-actions/thriftzone"
BACKUP_DIR="/tmp/thriftzone_backup"
TIMESTAMP=$(date +"%Y-%m-%d_%H-%M-%S")

mkdir -p "$BACKUP_DIR"
cd "$PROJECT_DIR"

# 1. Dump database PostgreSQL dari container db
docker compose exec -T db pg_dump -U thrift_user thriftzone_db | gzip > "$BACKUP_DIR/db_${TIMESTAMP}.sql.gz"

# 2. Arsipkan folder foto unggahan pengguna (uploads)
tar -czf "$BACKUP_DIR/uploads_${TIMESTAMP}.tar.gz" -C "$PROJECT_DIR" uploads

# 3. Unggah kedua arsip ke Google Cloud Storage
gcloud storage cp "$BACKUP_DIR/db_${TIMESTAMP}.sql.gz" "gs://${BUCKET_NAME}/daily/db/db_${TIMESTAMP}.sql.gz"
gcloud storage cp "$BACKUP_DIR/uploads_${TIMESTAMP}.tar.gz" "gs://${BUCKET_NAME}/daily/uploads/uploads_${TIMESTAMP}.tar.gz"

# 4. Bersihkan file sementara di VM
rm -rf "$BACKUP_DIR"

echo "[SUCCESS] Backup harian ThriftZone selesai pada ${TIMESTAMP}"
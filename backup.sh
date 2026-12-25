#!/usr/bin/env bash
# Backs up the database, the invoice PDFs and the uploaded order files while the portal is running.
# Run it on the server, for example nightly from cron (or from a workstation: ./deploy.sh backup).
# Files land in backups/ (db-*.sql.gz and files-*.tar.gz). The newest KEEP (default 30) are kept.
# Restore: ./deploy.sh restore backups/db-XXXX.sql.gz
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"
exec bash docker/remote-deploy.sh backup

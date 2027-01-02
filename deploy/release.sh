#!/usr/bin/env bash
# For the test platform only: a package straight from GitHub, without a signed release. Backup, tables, start, check, and back if it fails.
set -euo pipefail
cd /opt/tshala && chmod 755 tshala && exec ./tshala put "${1:?Which image?}"

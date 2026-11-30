#!/bin/sh
# Database terpisah untuk tes. Dijalankan sekali saat volume database pertama dibuat.
set -e
createdb -U "$POSTGRES_USER" -O "$POSTGRES_USER" pikat_test

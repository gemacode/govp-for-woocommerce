#!/usr/bin/env bash
set -euo pipefail

compose=(docker compose -f tests/docker-compose.yml)
cleanup() {
  "${compose[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || true
}
trap cleanup EXIT

"${compose[@]}" up --detach database wordpress

ready=0
for _ in $(seq 1 90); do
  if curl --fail --silent --output /dev/null http://localhost:8888/; then
    ready=1
    break
  fi
  sleep 2
done

if [[ "$ready" != "1" ]]; then
  "${compose[@]}" logs wordpress
  echo "WordPress did not become ready." >&2
  exit 1
fi

"${compose[@]}" run --rm cli wp --allow-root core install --url=http://localhost:8888 --title='GOVP native test' --admin_user=admin --admin_password=Native-Test-2026 --admin_email=native@example.test
"${compose[@]}" run --rm cli wp --allow-root plugin install woocommerce --activate
"${compose[@]}" run --rm cli wp --allow-root plugin activate govp-for-woocommerce
"${compose[@]}" run --rm cli wp --allow-root eval-file wp-content/plugins/govp-for-woocommerce/tests/native-smoke.php

echo "GOVP for WooCommerce native lifecycle passed."

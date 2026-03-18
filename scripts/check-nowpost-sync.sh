#!/usr/bin/env bash

set -euo pipefail

CONTAINER_NAME="nowpost-magento"
INCREMENT_ID="${1:-}"

if [[ -z "$INCREMENT_ID" ]]; then
  echo "Usage: ./check-nowpost-sync.sh <increment_id>"
  echo "Example: ./check-nowpost-sync.sh 000000004"
  exit 1
fi

if ! command -v docker >/dev/null 2>&1; then
  echo "Error: docker is not installed or not in PATH"
  exit 1
fi

echo "=== sales_order NowPost fields for increment: $INCREMENT_ID ==="
docker exec "$CONTAINER_NAME" php -r '
$increment = $argv[1] ?? "";
if ($increment === "") {
    fwrite(STDERR, "Missing increment id\n");
    exit(1);
}

$envPath = "/var/www/html/app/etc/env.php";
if (!file_exists($envPath)) {
    fwrite(STDERR, "Magento env.php not found: $envPath\n");
    exit(1);
}

$env = include $envPath;
$db = $env["db"]["connection"]["default"] ?? null;
if (!$db) {
    fwrite(STDERR, "Database config missing in env.php\n");
    exit(1);
}

$host = $db["host"] ?? "localhost";
$dbname = $db["dbname"] ?? "";
$username = $db["username"] ?? "";
$password = $db["password"] ?? "";

if ($dbname === "" || $username === "") {
    fwrite(STDERR, "Incomplete DB config in env.php\n");
    exit(1);
}

$dsn = "mysql:host={$host};dbname={$dbname};charset=utf8mb4";
$pdo = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$sql = "SELECT increment_id, nowpost_sync_status, nowpost_sync_error, nowpost_order_id, nowpost_order_number, nowpost_pickup_id, nowpost_pickup_name, nowpost_pickup_address, nowpost_pickup_fee, nowpost_pickup_currency, nowpost_pickup_eta, updated_at FROM sales_order WHERE increment_id = :increment_id ORDER BY entity_id DESC LIMIT 1";
$stmt = $pdo->prepare($sql);
$stmt->execute([":increment_id" => $increment]);
$row = $stmt->fetch();

if (!$row) {
    echo "No sales_order row found for increment_id={$increment}";
    exit(0);
}

echo json_encode($row, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
' "$INCREMENT_ID"

echo
echo "=== Recent NowPost lines: /var/www/html/var/log/system.log ==="
docker exec "$CONTAINER_NAME" sh -lc '
if [ -f /var/www/html/var/log/system.log ]; then
  grep -i "nowpost" /var/www/html/var/log/system.log | tail -n 80 || true
else
  echo "system.log not found"
fi
'

echo
echo "=== Recent NowPost lines: /var/www/html/var/log/debug.log ==="
docker exec "$CONTAINER_NAME" sh -lc '
if [ -f /var/www/html/var/log/debug.log ]; then
  grep -i "nowpost" /var/www/html/var/log/debug.log | tail -n 80 || true
else
  echo "debug.log not found"
fi
'

<?php
// Called by bootstrap/check.sh: verifies database connect, schema and admin seed.
require dirname(__DIR__) . '/bengelsystem_konfiguration.php';

$link = @mysqli_connect(MYSQL_HOST, MYSQL_BENUTZER, MYSQL_KENNWORT, MYSQL_DATENBANK);
if (!$link) {
    printf("  MISSING  connect to %s@%s/%s: %s\n", MYSQL_BENUTZER, MYSQL_HOST, MYSQL_DATENBANK, mysqli_connect_error());
    echo     "           -> sudo bootstrap/create-db_debian.sh\n";
    exit(1);
}
printf("  ok       connected to %s/%s\n", MYSQL_HOST, MYSQL_DATENBANK);

$res = @mysqli_query($link, "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '" . MYSQL_DATENBANK . "'");
$tables = $res ? (int)mysqli_fetch_row($res)[0] : 0;
if ($tables === 0) {
    echo "  MISSING  schema not loaded (0 tables) -> bootstrap/load-schema.sh\n";
    exit(1);
}
printf("  ok       schema loaded (%d tables)\n", $tables);

$res = @mysqli_query($link, "SELECT COUNT(*) FROM Helfer WHERE Admin = 1");
$admins = $res ? (int)mysqli_fetch_row($res)[0] : 0;
if ($admins === 0) {
    echo "  MISSING  no admin account -> bootstrap/load-schema.sh\n";
    exit(1);
}
echo "  ok       admin account present\n";

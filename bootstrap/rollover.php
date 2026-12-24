<?php
// Yearly rollover: move all shift dates to the next convention and optionally
// purge the helper accounts of the past year (they re-register; admins stay).
//
// Usage:
//   php bootstrap/rollover.php --from 2025-05-29 --to 2027-05-06
//     Shift all shift dates to the next convention. Dry run: shows every
//     UPDATE/DELETE and the affected row counts. --execute applies in one
//     transaction.
//   php bootstrap/rollover.php --purge-helfer --execute
//     Purge without shifting dates (--from/--to omitted).
//   ... --purge-helfer=12,13
//     Purge, but keep HelferID 12 and 13 too (admins are always kept).
//   ... --force
//     Apply even though the guard found no shifts on the --from date.
//
// Guard: the script refuses to shift when no Schicht starts on --from. After
// a successful shift none do, so a second run cannot silently move every
// date a second time.
//
// --purge-helfer deletes EinzelSchicht + Helfer rows of non-admin accounts
// (Admin = 0). Rows with Admin <> 0 or NULL survive. It can run with a date
// shift or alone.
//
// Dry-run counts are a snapshot taken in its own rolled-back transaction;
// --execute recomputes everything inside its transaction before committing.
//
// The date shift is linear (one fixed day offset for every date column).
// Date columns are discovered from information_schema (base tables only, so
// views like SchichtUebersicht are skipped) and survive schema changes.
// A warning is printed when the offset is not a whole number of weeks,
// because weekdays would then change.

require __DIR__ . '/../bengelsystem_konfiguration.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(MYSQL_HOST, MYSQL_BENUTZER, MYSQL_KENNWORT, MYSQL_DATENBANK);
$db->set_charset('utf8mb4');

$from = $to = null;
$execute = false;
$force = false;
$purge = false;
$keepIds = '';

$args = array_slice($argv, 1);
for ($i = 0; $i < count($args); $i++) {
    $arg = $args[$i];
    if ($arg === '--from' || $arg === '--to' || str_starts_with($arg, '--from=') || str_starts_with($arg, '--to=')) {
        $name = str_starts_with($arg, '--from') ? '--from' : '--to';
        $value = str_starts_with($arg, "$name=") ? substr($arg, strlen($name) + 1) : ($args[++$i] ?? null);
        if (!$value || str_starts_with($value, '--') || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            fwrite(STDERR, "missing or bad date for $name (expected YYYY-MM-DD)\n");
            exit(1);
        }
        if ($name === '--from') {
            $from = $value;
        } else {
            $to = $value;
        }
    } elseif ($arg === '--execute') {
        $execute = true;
    } elseif ($arg === '--force') {
        $force = true;
    } elseif ($arg === '--purge-helfer' || str_starts_with($arg, '--purge-helfer=')) {
        $purge = true;
        if (str_starts_with($arg, '--purge-helfer=')) {
            $ids = [];
            foreach (explode(',', substr($arg, strlen('--purge-helfer='))) as $id) {
                if ($id === '') {
                    continue; // tolerate trailing or doubled commas
                }
                if (!ctype_digit($id)) {
                    fwrite(STDERR, "bad keep list entry: '$id' (expected HelferID numbers)\n");
                    exit(1);
                }
                $ids[] = (int)$id; // int-cast: nothing non-numeric can reach the SQL
            }
            if (!$ids) {
                fwrite(STDERR, "keep list contains no IDs\n");
                exit(1);
            }
            $keepIds = implode(',', $ids);
        }
    } else {
        fwrite(STDERR, "unknown argument: $arg\n");
        exit(1);
    }
}

if (($from === null) !== ($to === null)) {
    fwrite(STDERR, "--from and --to must be given together\n");
    exit(1);
}
$doShift = $from !== null;
if (!$doShift && !$purge) {
    fwrite(STDERR, "nothing to do: pass --from/--to to shift dates and/or --purge-helfer to purge accounts\n");
    exit(1);
}

$days = 0;
if ($doShift) {
    $days = (new DateTime($from))->diff(new DateTime($to))->days
        * ((new DateTime($from)) <= (new DateTime($to)) ? 1 : -1);
    if ($days === 0) {
        fwrite(STDERR, "--from and --to are the same day, nothing to shift\n");
        exit(1);
    }
    printf("date offset: %+d days (%s -> %s)\n", $days, $from, $to);

    $range = $db->query("SELECT MIN(Von) AS lo, MAX(Bis) AS hi FROM Schicht")->fetch_assoc();
    if ($range['lo'] === null) {
        fwrite(STDERR, "Schicht table is empty - nothing to shift\n");
        exit(1);
    }
    $lo = new DateTime($range['lo']);
    $hi = new DateTime($range['hi']);
    printf("current range: %s .. %s\n", $lo->format('Y-m-d H:i'), $hi->format('Y-m-d H:i'));
    printf("after shift:   %s .. %s\n",
        $lo->modify("$days day")->format('Y-m-d H:i'),
        $hi->modify("$days day")->format('Y-m-d H:i'));

    if ($days % 7 !== 0) {
        fwrite(STDERR, "WARNING: offset is not a whole number of weeks - weekdays will change\n");
    }

    // Guard: the --from date must exist in the data. After a successful shift
    // it does not, so a second run cannot silently double-shift.
    $anchor = (int)$db->query(
        "SELECT COUNT(*) AS c FROM Schicht WHERE DATE(Von) = '"
        . $db->real_escape_string($from) . "'"
    )->fetch_assoc()['c'];
    if ($anchor === 0 && !$force) {
        fwrite(STDERR, "no shifts start on the --from date $from - the data was probably already\n"
            . "shifted (or --from is wrong). Running again would move every date AGAIN.\n"
            . "Use --force to apply anyway.\n");
        exit(1);
    }
}

echo $execute ? "EXECUTE\n" : "DRY RUN (add --execute to apply)\n";
$db->begin_transaction();
try {
    if ($doShift) {
        $columns = $db->query(
            "SELECT c.TABLE_NAME, c.COLUMN_NAME
             FROM information_schema.COLUMNS c
             JOIN information_schema.TABLES t
               ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
             WHERE c.TABLE_SCHEMA = DATABASE()
               AND t.TABLE_TYPE = 'BASE TABLE'
               AND c.DATA_TYPE IN ('date', 'datetime', 'timestamp')
             ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION"
        );
        while ($col = $columns->fetch_assoc()) {
            // Identifiers come from information_schema; double any backtick so
            // even a hostile name only fails cleanly instead of breaking out.
            $table = str_replace('`', '``', $col['TABLE_NAME']);
            $column = str_replace('`', '``', $col['COLUMN_NAME']);
            $db->query(
                "UPDATE `$table` SET `$column` = `$column` + INTERVAL $days DAY"
            );
            printf("  shift  %-18s %-8s %4d rows\n", $col['TABLE_NAME'], $col['COLUMN_NAME'], $db->affected_rows);
        }
    }

    if ($purge) {
        // Keep-list excludes IDs from the purge. Joined statements qualify the
        // column with the h. alias (HelferID exists in both tables); the
        // single-table DELETE uses the bare name. The keep clause is ANDed
        // with Admin = 0 — never OR them without parentheses, or the keep
        // list would widen the delete set instead of narrowing it.
        $keepJoin = $keepIds !== '' ? " AND h.HelferID NOT IN ($keepIds)" : '';
        $keepPlain = $keepIds !== '' ? " AND HelferID NOT IN ($keepIds)" : '';
        $leiter = (int)$db->query(
            "SELECT COUNT(*) AS c FROM Dienst d
             JOIN Helfer h ON h.HelferID = d.Leiter
             WHERE h.Admin = 0$keepJoin"
        )->fetch_assoc()['c'];
        if ($leiter > 0) {
            printf("  note   %-18s %-8s %4d Dienste lose their Leiter (FK sets NULL)\n",
                'Dienst', '(purge)', $leiter);
        }
        $db->query(
            "DELETE e FROM EinzelSchicht e
             JOIN Helfer h ON h.HelferID = e.HelferID
             WHERE h.Admin = 0$keepJoin"
        );
        printf("  purge  %-18s %-8s %4d rows\n", 'EinzelSchicht', '(assign)', $db->affected_rows);
        $db->query("DELETE FROM Helfer WHERE Admin = 0$keepPlain");
        printf("  purge  %-18s %-8s %4d rows\n", 'Helfer', '(accounts)', $db->affected_rows);
    }

    if ($execute) {
        $db->commit();
        echo "committed\n";
        if ($doShift) {
            echo "next: set \$start_date = new DateTimeImmutable(\"$to\");"
               . " in bengelsystem_konfiguration.php\n";
        }
    } else {
        $db->rollback();
        echo "rolled back (dry run)\n";
    }
} catch (Throwable $e) {
    $db->rollback();
    fwrite(STDERR, 'aborted, rolled back: ' . $e->getMessage() . "\n");
    exit(1);
}

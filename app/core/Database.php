<?php
/**
 * Database — a thin PDO wrapper shared by every model.
 * One connection per request, opened lazily on first use.
 */
class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            // A DB_HOST containing a slash is a unix socket path, which is how
            // XAMPP on macOS and most Linux installs expose MySQL. Anything
            // else is treated as a hostname, which is the Windows default.
            $dsn = str_contains(DB_HOST, '/')
                ? 'mysql:unix_socket=' . substr(DB_HOST, strpos(DB_HOST, '/'))
                  . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET
                : 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

            try {
                self::$pdo = new PDO($dsn, DB_USER, DB_PASS, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);

                /*
                 * Put the database on the same clock as PHP.
                 *
                 * MySQL defaults to the server's timezone, which on a hosted
                 * account is usually UTC, while PHP here is set to Manila.
                 * Anything written by SQL and compared in PHP — or the other
                 * way round — is then eight hours out. That is not a display
                 * bug: a verification code whose expiry MySQL writes as
                 * "now + 15 minutes" is already eight hours stale by PHP's
                 * reckoning, so every code is born expired and no one can
                 * reset a password or finish signing up.
                 *
                 * Set as a numeric offset rather than a named zone, because
                 * named zones need the timezone tables loaded and a default
                 * XAMPP does not have them.
                 */
                self::$pdo->exec("SET time_zone = '" . date('P') . "'");

                /*
                 * Lenient SQL mode, the same on every host.
                 *
                 * Hostinger's MySQL/MariaDB runs in STRICT mode, the old
                 * InfinityFree database did not. In strict mode a form field
                 * left blank — an empty birthdate, no sex chosen, a blank
                 * number — makes the whole save fail ("Incorrect date value:
                 * ''"), which is exactly how "editing does not save" looked.
                 * Blank values are also turned into NULL before saving (see
                 * Model), so this is the safety net, not the fix.
                 */
                try {
                    self::$pdo->exec("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
                } catch (PDOException $e) {
                    // Not allowed on this server: the Model clean-up still applies.
                }
            } catch (PDOException $e) {
                if (DEBUG) {
                    die('<pre style="font:14px monospace;padding:24px">Database connection failed: '
                        . htmlspecialchars($e->getMessage())
                        . "\n\nStart MySQL in XAMPP, then import database/schema.sql.</pre>");
                }
                die('Service unavailable.');
            }
        }
        return self::$pdo;
    }

    /** Run a prepared statement and return the statement. */
    public static function run(string $sql, array $params = []): PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** All matching rows. */
    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    /** The first matching row, or null. */
    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** A single scalar from the first column. */
    public static function scalar(string $sql, array $params = [])
    {
        return self::run($sql, $params)->fetchColumn();
    }

    public static function lastId(): int
    {
        return (int) self::pdo()->lastInsertId();
    }
}

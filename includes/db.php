<?php
/**
 * Datenbankverbindung (PDO / MariaDB)
 * Gibt eine Singleton-PDO-Instanz zurück.
 */
function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
    );
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        // Bei Verbindungsfehler: App läuft weiter, History-Features deaktiviert
        $pdo = null;
        error_log('DB connection failed: ' . $e->getMessage());
    }
    return $pdo;
}

/**
 * Gibt true zurück wenn die DB verfügbar ist.
 */
function db_available(): bool {
    return db() !== null;
}

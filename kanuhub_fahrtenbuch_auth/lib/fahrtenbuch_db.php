<?php
/**
 * Fahrtenbuch — PDO-Verbindung zur Fahrtenbuch-Datenbank
 *
 * Nutzung in REDAXO-Modulen:
 *   require_once rex_path::base('addons/kanuhub_fahrtenbuch_auth/lib/fahrtenbuch_db.php');
 *   $pdo = FahrtenbuchDB::getConnection();
 *
 * WICHTIG: Die Zugangsdaten unten sind Platzhalter. Vor Inbetriebnahme
 * mit den realen Daten eurer Fahrtenbuch-Datenbank befüllen — oder besser
 * über eine externe Konfigurationsdatei laden.
 */

class FahrtenbuchDB
{
    private static ?PDO $instance = null;

    private static string $host     = 'localhost';
    private static string $dbname   = 'fahrtenbuch';
    private static string $user     = 'fahrtenbuch';
    private static string $password = 'CHANGE_ME';
    private static string $charset  = 'utf8mb4';

    /**
     * Gibt eine PDO-Instanz zurück (Singleton).
     */
    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                self::$host,
                self::$dbname,
                self::$charset
            );
            self::$instance = new PDO($dsn, self::$user, self::$password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }
        return self::$instance;
    }

    // Direktzugriff als Funktion (Kurzform)
    public static function getInstance(): PDO
    {
        return self::getConnection();
    }
}

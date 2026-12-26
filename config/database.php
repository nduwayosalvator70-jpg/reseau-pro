<?php

require_once __DIR__ . '/env.php';
Env::load(__DIR__ . '/../.env');

class Database
{
    private static ?PDO $connection = null;

    public static function connect(): PDO
    {
        if (self::$connection) {
            return self::$connection;
        }

        $host = $_ENV['DB_HOST'];
        $dbname = $_ENV['DB_NAME'];
        $user = $_ENV['DB_USER'];
        $pass = $_ENV['DB_PASS'];
        $charset = $_ENV['DB_CHARSET'];

        $dsn = "mysql:host=$host;dbname=$dbname;charset=$charset";

        self::$connection = new PDO(
            $dsn,
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );

        return self::$connection;
    }

    // ✅ message de succès (test/debug)
    public static function testConnection(): array
    {
        try {
            $conn = self::connect();

            $stmt = $conn->query("SELECT 1 AS status");
            $result = $stmt->fetch();

            return [
                "success" => true,
                "message" => "Connexion à la base de données réussie",
                "data" => $result
            ];

        } catch (PDOException $e) {
            return [
                "success" => false,
                "message" => "Erreur de connexion",
                "error" => $e->getMessage()
            ];
        }
    }
}
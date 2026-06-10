<?php
class Database {
    private $host   = 'localhost';
    private $dbname = 'dms';
    private $user   = 'root';
    private $pass   = '';
    private $conn;

    public function connect() {
        if ($this->conn) return $this->conn;
        try {
            $dsn = "mysql:host={$this->host};dbname={$this->dbname};charset=utf8mb4";
            $this->conn = new PDO($dsn, $this->user, $this->pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            die('<p style="font-family:sans-serif;padding:30px;color:#c62828;">Database connection failed: ' . htmlspecialchars($e->getMessage()) . '</p>');
        }
        return $this->conn;
    }
}

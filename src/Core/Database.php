<?php

declare(strict_types=1);

/**
 * DearMenu – PDO Singleton Database Wrapper
 *
 * Thread-safe, strict prepared transactions, typed fetch.
 * No emulation, exception on every error.
 */

namespace DearMenu\Core;

use PDO;
use PDOException;
use PDOStatement;

final class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;
    private int $transactionDepth = 0;

    private function __construct()
    {
        $cfg = require dirname(__DIR__, 2) . '/config/app.php';
        $db  = $cfg['db'];

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $db['host'], $db['port'], $db['name'], $db['charset']
        );

        $this->pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$db['charset']} COLLATE utf8mb4_unicode_ci",
            PDO::ATTR_PERSISTENT         => false,
        ]);
    }

    private function __clone() {}

    public function __wakeup(): void
    {
        throw new \RuntimeException('Cannot unserialize singleton.');
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    // ── Query Shortcuts ──────────────────────────────

    /**
     * Prepare + execute in one call.
     * @param array<string, mixed> $params
     */
    public function query(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        $this->bindValues($stmt, $params);
        $stmt->execute();
        return $stmt;
    }

    /**
     * Fetch a single row or null.
     * @param array<string, mixed> $params
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return $row !== false ? $row : null;
    }

    /**
     * Fetch all rows.
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    /**
     * Execute an INSERT and return the last insert ID.
     */
    public function insert(string $sql, array $params = []): string
    {
        $this->query($sql, $params);
        return $this->pdo->lastInsertId();
    }

    /**
     * Execute an UPDATE/DELETE and return affected row count.
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    // ── Transactions ─────────────────────────────────

    public function beginTransaction(): bool
    {
        if ($this->transactionDepth === 0) {
            $result = $this->pdo->beginTransaction();
            $this->transactionDepth = 1;
            return $result;
        }
        $this->transactionDepth++;
        return $this->pdo->exec("SAVEPOINT LEVEL{$this->transactionDepth}") !== false;
    }

    public function commit(): bool
    {
        if ($this->transactionDepth <= 1) {
            $this->transactionDepth = 0;
            return $this->pdo->commit();
        }
        $this->transactionDepth--;
        return true;
    }

    public function rollBack(): bool
    {
        if ($this->transactionDepth <= 1) {
            $this->transactionDepth = 0;
            return $this->pdo->rollBack();
        }
        $this->transactionDepth--;
        $this->pdo->exec("ROLLBACK TO SAVEPOINT LEVEL" . ($this->transactionDepth + 1));
        return true;
    }

    // ── Internal ─────────────────────────────────────

    /**
     * Bind values with explicit PDO type detection.
     * @param array<string, mixed> $params
     */
    private function bindValues(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $key => $value) {
            $param = is_string($key) ? ':' . ltrim($key, ':') : $key;
            $type  = match (true) {
                is_int($value)    => PDO::PARAM_INT,
                is_bool($value)   => PDO::PARAM_BOOL,
                is_null($value)   => PDO::PARAM_NULL,
                default           => PDO::PARAM_STR,
            };
            $stmt->bindValue($param, $value, $type);
        }
    }
}

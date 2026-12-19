<?php

declare(strict_types=1);

namespace FdroidWeb\Core;

/**
 * PDO 存储（sqlite / mysql / pgsql 任一驱动），表结构极简：kv(key,value) + favorites(owner,package)。
 * 连接由 DSN 控制，例如：
 *   sqlite:/path/to/app.sqlite   mysql:host=...;dbname=...   pgsql:host=...;dbname=...
 */
final class PdoStorage implements StorageInterface
{
    private \PDO $pdo;
    private string $driver;

    public function __construct(string $dsn, ?string $user = null, ?string $password = null)
    {
        if (!class_exists(\PDO::class)) {
            throw new \RuntimeException('PDO 扩展不可用');
        }
        $this->driver = strtolower((string) parse_url($dsn, PHP_URL_SCHEME) ?: strstr($dsn, ':', true));
        $options = [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC];
        $this->pdo = new \PDO($dsn, $user, $password, $options);
        $this->migrate();
    }

    private function migrate(): void
    {
        $auto = $this->driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : ($this->driver === 'mysql' ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'SERIAL PRIMARY KEY');
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS fd_kv (k VARCHAR(191) PRIMARY KEY, v TEXT NOT NULL, updated_at INTEGER NOT NULL)");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS fd_favorites (owner VARCHAR(191) NOT NULL, package VARCHAR(191) NOT NULL, PRIMARY KEY (owner, package))");
        unset($auto);
    }

    public function describe(): array
    {
        return ['pdo:' . $this->driver];
    }

    public function get(string $key): ?string
    {
        $st = $this->pdo->prepare('SELECT v FROM fd_kv WHERE k = ?');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string) $v;
    }

    public function set(string $key, string $value): void
    {
        $sql = $this->driver === 'mysql'
            ? 'INSERT INTO fd_kv (k, v, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = VALUES(updated_at)'
            : 'INSERT INTO fd_kv (k, v, updated_at) VALUES (?, ?, ?) ON CONFLICT (k) DO UPDATE SET v = excluded.v, updated_at = excluded.updated_at';
        $this->pdo->prepare($sql)->execute([$key, $value, time()]);
    }

    public function delete(string $key): void
    {
        $this->pdo->prepare('DELETE FROM fd_kv WHERE k = ?')->execute([$key]);
    }

    public function favorites(string $owner): array
    {
        $st = $this->pdo->prepare('SELECT package FROM fd_favorites WHERE owner = ? ORDER BY package');
        $st->execute([$owner]);
        return array_map('strval', $st->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function addFavorite(string $owner, string $packageName): void
    {
        $sql = $this->driver === 'pgsql'
            ? 'INSERT INTO fd_favorites (owner, package) VALUES (?, ?) ON CONFLICT DO NOTHING'
            : ($this->driver === 'sqlite' ? 'INSERT OR IGNORE INTO fd_favorites (owner, package) VALUES (?, ?)' : 'INSERT IGNORE INTO fd_favorites (owner, package) VALUES (?, ?)');
        $this->pdo->prepare($sql)->execute([$owner, $packageName]);
    }

    public function removeFavorite(string $owner, string $packageName): void
    {
        $this->pdo->prepare('DELETE FROM fd_favorites WHERE owner = ? AND package = ?')->execute([$owner, $packageName]);
    }
}

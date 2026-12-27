<?php

declare(strict_types=1);

namespace Wpdew\Order\Razom;

use PDO;
use PDOException;

class Storage
{
    /** @var string */
    private $baseDir;

    /** @var string */
    private $dbPath;

    /** @var PDO|null */
    private $pdo;

    public function __construct(string $baseDir)
    {
        $this->baseDir = rtrim($baseDir, '/');
        $this->dbPath = $this->baseDir . '/.secure/razom_database.db';
        $this->pdo = null;
    }

    public function getDatabasePath(): string
    {
        return $this->dbPath;
    }

    public function db(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $this->ensurePath();

        $this->pdo = new PDO('sqlite:' . $this->dbPath);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec('PRAGMA foreign_keys = ON');

        $this->initDatabase($this->pdo);

        return $this->pdo;
    }

    public function getCurrentAdmin(): ?array
    {
        $stmt = $this->db()->query('SELECT id, email, nickname, name, telegram, instagram, password FROM users ORDER BY id ASC LIMIT 1');
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function updateAdminCredentials(
        int $userId,
        string $nickname,
        string $email,
        string $newPassword = '',
        string $telegram = '',
        string $instagram = ''
    ): void {
        if ($newPassword !== '') {
            $stmt = $this->db()->prepare(
                'UPDATE users
                 SET nickname = :nickname, email = :email, password = :password, telegram = :telegram, instagram = :instagram
                 WHERE id = :id'
            );
            $stmt->execute([
                ':id' => $userId,
                ':nickname' => $nickname,
                ':email' => $email,
                ':password' => password_hash($newPassword, PASSWORD_DEFAULT),
                ':telegram' => $telegram,
                ':instagram' => $instagram,
            ]);
            return;
        }

        $stmt = $this->db()->prepare(
            'UPDATE users
             SET nickname = :nickname, email = :email, telegram = :telegram, instagram = :instagram
             WHERE id = :id'
        );
        $stmt->execute([
            ':id' => $userId,
            ':nickname' => $nickname,
            ':email' => $email,
            ':telegram' => $telegram,
            ':instagram' => $instagram,
        ]);
    }

    public function verifyAdmin(string $identifier, string $password): ?int
    {
        $stmt = $this->db()->prepare(
            'SELECT id, password FROM users WHERE nickname = :identifier OR email = :identifier LIMIT 1'
        );
        $stmt->execute([':identifier' => $identifier]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        if (!password_verify($password, (string) $row['password'])) {
            return null;
        }

        $id = (int) $row['id'];
        $this->db()->prepare('UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = :id')
            ->execute([':id' => $id]);

        return $id;
    }

    public function getIntegrations(): array
    {
        $stmt = $this->db()->query(
            'SELECT id, integration_name, integration_label, is_enabled, settings FROM integrations ORDER BY id ASC'
        );

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $settings = json_decode((string) $row['settings'], true);
            $row['settings'] = is_array($settings) ? $settings : [];
            $row['is_enabled'] = (int) $row['is_enabled'];
        }
        unset($row);

        return $rows;
    }

    public function getEnabledIntegrationsMap(): array
    {
        $result = [];
        foreach ($this->getIntegrations() as $integration) {
            if ((int) $integration['is_enabled'] !== 1) {
                continue;
            }
            $result[(string) $integration['integration_name']] = $integration['settings'];
        }

        return $result;
    }

    public function updateIntegration(int $id, bool $isEnabled, array $settings): void
    {
        $stmt = $this->db()->prepare(
            'UPDATE integrations
             SET is_enabled = :is_enabled, settings = :settings, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $stmt->execute([
            ':id' => $id,
            ':is_enabled' => $isEnabled ? 1 : 0,
            ':settings' => json_encode($settings, JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function getBlockedIps(): array
    {
        $stmt = $this->db()->query('SELECT id, ip_address, description, created_at FROM blocked_ips ORDER BY id DESC');
        return $stmt->fetchAll();
    }

    public function isBlockedIp(string $ip): bool
    {
        $stmt = $this->db()->prepare('SELECT id FROM blocked_ips WHERE ip_address = :ip LIMIT 1');
        $stmt->execute([':ip' => $ip]);
        return (bool) $stmt->fetch();
    }

    public function addBlockedIp(string $ip, string $description = ''): void
    {
        $stmt = $this->db()->prepare(
            'INSERT OR IGNORE INTO blocked_ips (ip_address, description, created_at) VALUES (:ip, :description, CURRENT_TIMESTAMP)'
        );
        $stmt->execute([
            ':ip' => $ip,
            ':description' => $description,
        ]);
    }

    public function deleteBlockedIp(int $id): void
    {
        $stmt = $this->db()->prepare('DELETE FROM blocked_ips WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    public function createOrder(array $orderData): int
    {
        $stmt = $this->db()->prepare(
            'INSERT INTO orders (
                name, phone, product_id, product_title, product_price, count, total_sum,
                comment, payment, delivery, delivery_adress,
                additional_1, additional_2, additional_3, additional_4,
                upsells, utm_source, utm_medium, utm_term, utm_content, utm_campaign,
                ip_address, user_agent, is_spam, created_at, updated_at
            ) VALUES (
                :name, :phone, :product_id, :product_title, :product_price, :count, :total_sum,
                :comment, :payment, :delivery, :delivery_adress,
                :additional_1, :additional_2, :additional_3, :additional_4,
                :upsells, :utm_source, :utm_medium, :utm_term, :utm_content, :utm_campaign,
                :ip_address, :user_agent, :is_spam, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            )'
        );

        $stmt->execute([
            ':name' => $orderData['name'] ?? '',
            ':phone' => $orderData['phone'] ?? '',
            ':product_id' => $orderData['product_id'] ?? '',
            ':product_title' => $orderData['product_title'] ?? '',
            ':product_price' => $orderData['product_price'] ?? 0,
            ':count' => $orderData['count'] ?? 1,
            ':total_sum' => $orderData['total_sum'] ?? 0,
            ':comment' => $orderData['comment'] ?? '',
            ':payment' => $orderData['payment'] ?? '',
            ':delivery' => $orderData['delivery'] ?? '',
            ':delivery_adress' => $orderData['delivery_adress'] ?? '',
            ':additional_1' => $orderData['additional_1'] ?? '',
            ':additional_2' => $orderData['additional_2'] ?? '',
            ':additional_3' => $orderData['additional_3'] ?? '',
            ':additional_4' => $orderData['additional_4'] ?? '',
            ':upsells' => $orderData['upsells'] ?? '',
            ':utm_source' => $orderData['utm_source'] ?? '',
            ':utm_medium' => $orderData['utm_medium'] ?? '',
            ':utm_term' => $orderData['utm_term'] ?? '',
            ':utm_content' => $orderData['utm_content'] ?? '',
            ':utm_campaign' => $orderData['utm_campaign'] ?? '',
            ':ip_address' => $orderData['ip_address'] ?? '',
            ':user_agent' => $orderData['user_agent'] ?? '',
            ':is_spam' => (int) ($orderData['is_spam'] ?? 0),
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function getOrders(int $limit = 100, int $offset = 0): array
    {
        $stmt = $this->db()->prepare('SELECT * FROM orders ORDER BY id DESC LIMIT :limit OFFSET :offset');
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function deleteOrder(int $id): void
    {
        $stmt = $this->db()->prepare('DELETE FROM orders WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    private function ensurePath(): void
    {
        if (!is_dir($this->baseDir)) {
            mkdir($this->baseDir, 0775, true);
        }

        $secureDir = dirname($this->dbPath);
        if (!is_dir($secureDir)) {
            mkdir($secureDir, 0700, true);
        }
    }

    private function initDatabase(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT UNIQUE NOT NULL,
                nickname TEXT UNIQUE NOT NULL,
                telegram TEXT,
                instagram TEXT,
                password TEXT NOT NULL,
                name TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_login DATETIME
            )'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS integrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                integration_name TEXT UNIQUE NOT NULL,
                integration_label TEXT NOT NULL,
                is_enabled INTEGER DEFAULT 0,
                settings TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS blocked_ips (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ip_address TEXT UNIQUE NOT NULL,
                description TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                phone TEXT NOT NULL,
                product_id TEXT,
                product_title TEXT,
                product_price REAL,
                count INTEGER DEFAULT 1,
                total_sum REAL,
                comment TEXT,
                payment TEXT,
                delivery TEXT,
                delivery_adress TEXT,
                additional_1 TEXT,
                additional_2 TEXT,
                additional_3 TEXT,
                additional_4 TEXT,
                upsells TEXT,
                utm_source TEXT,
                utm_medium TEXT,
                utm_term TEXT,
                utm_content TEXT,
                utm_campaign TEXT,
                ip_address TEXT,
                user_agent TEXT,
                is_spam INTEGER DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS upsale_products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                old_price REAL NOT NULL,
                new_price REAL NOT NULL,
                image TEXT NOT NULL,
                description TEXT DEFAULT "",
                is_active INTEGER DEFAULT 1,
                is_razom INTEGER DEFAULT 1,
                sort_order INTEGER DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS upsale_block_settings (
                setting_key TEXT PRIMARY KEY,
                setting_value TEXT NOT NULL,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS product_pricing (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL,
                product_name TEXT NOT NULL,
                old_price REAL NOT NULL,
                new_price REAL NOT NULL,
                facebook_pixel TEXT,
                tiktok_pixel TEXT,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $usersCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($usersCount === 0) {
            $stmt = $pdo->prepare(
                'INSERT INTO users (email, nickname, password, name) VALUES (:email, :nickname, :password, :name)'
            );
            $stmt->execute([
                ':email' => 'admin@admin.com',
                ':nickname' => 'admin',
                ':password' => password_hash('admin12345', PASSWORD_DEFAULT),
                ':name' => 'Administrator',
            ]);
        }

        $defaultIntegrations = [
            ['name' => 'internal_orders', 'label' => 'Internal Orders', 'settings' => []],
            ['name' => 'google_sheets', 'label' => 'Google Sheets', 'settings' => ['url' => '']],
            ['name' => 'telegram', 'label' => 'Telegram', 'settings' => ['token' => '', 'chat_id' => '', 'spam_chat_id' => '']],
            ['name' => 'email', 'label' => 'Email', 'settings' => ['email' => '']],
            ['name' => 'lp_crm', 'label' => 'LP-CRM', 'settings' => ['token' => '', 'address' => '', 'office' => '1']],
            ['name' => 'salesdrive', 'label' => 'SalesDrive', 'settings' => ['token' => '', 'sources' => '']],
            ['name' => 'keycrm', 'label' => 'KeyCRM', 'settings' => ['token' => '', 'sources' => '', 'voronka' => '']],
            ['name' => 'ebash_crm', 'label' => 'Ebash CRM', 'settings' => ['token' => '', 'address' => '', 'office' => '1']],
            ['name' => 'keepin_crm', 'label' => 'KeepinCRM', 'settings' => ['token' => '']],
            ['name' => 'magnetstore', 'label' => 'Magnetstore', 'settings' => ['token' => '', 'tenant' => '']],
            ['name' => 'voiptime', 'label' => 'VoipTime CRM', 'settings' => ['api_key' => '', 'crm_url' => '', 'shop_id' => '1', 'project_id' => '1']],
            ['name' => 'bayer_stat', 'label' => 'Bayer Stat', 'settings' => ['url' => '', 'user_key' => '']],
        ];

        $stmt = $pdo->prepare(
            'INSERT OR IGNORE INTO integrations (integration_name, integration_label, is_enabled, settings)
             VALUES (:name, :label, 0, :settings)'
        );

        foreach ($defaultIntegrations as $integration) {
            $stmt->execute([
                ':name' => $integration['name'],
                ':label' => $integration['label'],
                ':settings' => json_encode($integration['settings'], JSON_UNESCAPED_UNICODE),
            ]);
        }

        $defaultBlockedIps = [
            ['ip' => '134.249.248.30', 'description' => 'Spam IP'],
            ['ip' => '2a03:2260:10:22:19c2:7b5e:5809:a0cc', 'description' => 'Spam IP'],
        ];

        $ipStmt = $pdo->prepare(
            'INSERT OR IGNORE INTO blocked_ips (ip_address, description) VALUES (:ip, :description)'
        );

        foreach ($defaultBlockedIps as $item) {
            $ipStmt->execute([
                ':ip' => $item['ip'],
                ':description' => $item['description'],
            ]);
        }
    }
}

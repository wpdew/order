<?php

declare(strict_types=1);

namespace Wpdew\Order\Razom;

class AdminPanel
{
    /** @var Storage */
    private $storage;

    public function __construct(Storage $storage)
    {
        $this->storage = $storage;
    }

    public function handle(array $server, array $get, array $post, array &$session): string
    {
        $this->ensureSessionToken($session);
        $errors = [];
        $success = '';

        if (($server['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!$this->validateCsrf($post, $session)) {
                $errors[] = 'Invalid CSRF token.';
            } else {
                $action = isset($post['action']) ? (string) $post['action'] : '';
                if ($action === 'login') {
                    $identifier = trim((string) ($post['identifier'] ?? ''));
                    $password = (string) ($post['password'] ?? '');
                    $adminId = $this->storage->verifyAdmin($identifier, $password);
                    if ($adminId === null) {
                        $errors[] = 'Invalid credentials.';
                    } else {
                        $session['razom_admin_user_id'] = $adminId;
                        $success = 'Login successful.';
                    }
                } elseif ($action === 'logout') {
                    unset($session['razom_admin_user_id']);
                    $success = 'Logged out.';
                } elseif ($this->isAuthenticated($session)) {
                    if ($action === 'update_integration') {
                        $id = (int) ($post['id'] ?? 0);
                        $enabled = isset($post['is_enabled']) && $post['is_enabled'] === '1';
                        $settingsText = trim((string) ($post['settings'] ?? '{}'));
                        $settings = json_decode($settingsText, true);
                        if (!is_array($settings)) {
                            $errors[] = 'Settings must be valid JSON.';
                        } else {
                            $this->storage->updateIntegration($id, $enabled, $settings);
                            $success = 'Integration updated.';
                        }
                    } elseif ($action === 'add_blocked_ip') {
                        $ip = trim((string) ($post['ip_address'] ?? ''));
                        $description = trim((string) ($post['description'] ?? ''));
                        if ($ip === '') {
                            $errors[] = 'IP is required.';
                        } else {
                            $this->storage->addBlockedIp($ip, $description);
                            $success = 'Blocked IP added.';
                        }
                    } elseif ($action === 'delete_blocked_ip') {
                        $this->storage->deleteBlockedIp((int) ($post['id'] ?? 0));
                        $success = 'Blocked IP deleted.';
                    } elseif ($action === 'delete_order') {
                        $this->storage->deleteOrder((int) ($post['id'] ?? 0));
                        $success = 'Order deleted.';
                    } elseif ($action === 'update_admin') {
                        $admin = $this->storage->getCurrentAdmin();
                        if (!$admin) {
                            $errors[] = 'Admin user not found.';
                        } else {
                            $nickname = trim((string) ($post['nickname'] ?? ''));
                            $email = trim((string) ($post['email'] ?? ''));
                            $telegram = trim((string) ($post['telegram'] ?? ''));
                            $instagram = trim((string) ($post['instagram'] ?? ''));
                            $newPassword = trim((string) ($post['new_password'] ?? ''));
                            if ($nickname === '' || $email === '') {
                                $errors[] = 'Nickname and email are required.';
                            } else {
                                $this->storage->updateAdminCredentials(
                                    (int) $admin['id'],
                                    $nickname,
                                    $email,
                                    $newPassword,
                                    $telegram,
                                    $instagram
                                );
                                $success = 'Admin profile updated.';
                            }
                        }
                    }
                } else {
                    $errors[] = 'Authentication required.';
                }
            }
        }

        if (!$this->isAuthenticated($session)) {
            return $this->renderLogin($session, $errors, $success);
        }

        return $this->renderDashboard($session, $errors, $success);
    }

    private function renderLogin(array $session, array $errors, string $success): string
    {
        $csrf = htmlspecialchars((string) $session['razom_csrf_token'], ENT_QUOTES, 'UTF-8');
        return '<!doctype html><html><head><meta charset="utf-8"><title>Razom Admin</title>' .
            $this->baseStyles() .
            '</head><body><main class="wrap"><h1>Razom Admin Login</h1>' .
            $this->renderMessages($errors, $success) .
            '<form method="post">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="login">
                <label>Nickname or email<input name="identifier" required></label>
                <label>Password<input type="password" name="password" required></label>
                <button type="submit">Login</button>
            </form>
            <p class="hint">Default: admin / admin12345</p>
            </main></body></html>';
    }

    private function renderDashboard(array $session, array $errors, string $success): string
    {
        $csrf = htmlspecialchars((string) $session['razom_csrf_token'], ENT_QUOTES, 'UTF-8');
        $integrations = $this->storage->getIntegrations();
        $orders = $this->storage->getOrders(100, 0);
        $blockedIps = $this->storage->getBlockedIps();
        $admin = $this->storage->getCurrentAdmin();

        $html = '<!doctype html><html><head><meta charset="utf-8"><title>Razom Admin</title>' .
            $this->baseStyles() .
            '</head><body><main class="wrap wide"><h1>Razom Admin</h1>' .
            $this->renderMessages($errors, $success) .
            '<form method="post" class="inline">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="logout">
                <button type="submit">Logout</button>
            </form>';

        if ($admin) {
            $html .= '<section><h2>Admin profile</h2><form method="post">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="update_admin">
                <label>Nickname<input name="nickname" value="' . htmlspecialchars((string) $admin['nickname'], ENT_QUOTES, 'UTF-8') . '" required></label>
                <label>Email<input name="email" value="' . htmlspecialchars((string) $admin['email'], ENT_QUOTES, 'UTF-8') . '" required></label>
                <label>Telegram<input name="telegram" value="' . htmlspecialchars((string) ($admin['telegram'] ?? ''), ENT_QUOTES, 'UTF-8') . '"></label>
                <label>Instagram<input name="instagram" value="' . htmlspecialchars((string) ($admin['instagram'] ?? ''), ENT_QUOTES, 'UTF-8') . '"></label>
                <label>New password (optional)<input type="password" name="new_password"></label>
                <button type="submit">Save admin profile</button>
            </form></section>';
        }

        $html .= '<section><h2>Integrations</h2>';
        foreach ($integrations as $integration) {
            $html .= '<form method="post" class="card">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="update_integration">
                <input type="hidden" name="id" value="' . (int) $integration['id'] . '">
                <h3>' . htmlspecialchars((string) $integration['integration_label'], ENT_QUOTES, 'UTF-8') . '</h3>
                <label><input type="checkbox" name="is_enabled" value="1"' . ((int) $integration['is_enabled'] === 1 ? ' checked' : '') . '> Enabled</label>
                <label>Settings JSON<textarea name="settings" rows="4">' . htmlspecialchars((string) json_encode($integration['settings'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), ENT_QUOTES, 'UTF-8') . '</textarea></label>
                <button type="submit">Save integration</button>
            </form>';
        }
        $html .= '</section>';

        $html .= '<section><h2>Blocked IPs</h2><form method="post">
            <input type="hidden" name="csrf_token" value="' . $csrf . '">
            <input type="hidden" name="action" value="add_blocked_ip">
            <label>IP address<input name="ip_address" required></label>
            <label>Description<input name="description"></label>
            <button type="submit">Add blocked IP</button>
        </form>';
        foreach ($blockedIps as $ip) {
            $html .= '<form method="post" class="inline">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="delete_blocked_ip">
                <input type="hidden" name="id" value="' . (int) $ip['id'] . '">
                <span>' . htmlspecialchars((string) $ip['ip_address'], ENT_QUOTES, 'UTF-8') . ' — ' . htmlspecialchars((string) $ip['description'], ENT_QUOTES, 'UTF-8') . '</span>
                <button type="submit">Delete</button>
            </form>';
        }
        $html .= '</section>';

        $html .= '<section><h2>Last 100 orders</h2>';
        foreach ($orders as $order) {
            $html .= '<form method="post" class="card">
                <input type="hidden" name="csrf_token" value="' . $csrf . '">
                <input type="hidden" name="action" value="delete_order">
                <input type="hidden" name="id" value="' . (int) $order['id'] . '">
                <div><b>#' . (int) $order['id'] . '</b> ' . htmlspecialchars((string) $order['created_at'], ENT_QUOTES, 'UTF-8') . '</div>
                <div>' . htmlspecialchars((string) $order['name'], ENT_QUOTES, 'UTF-8') . ' / ' . htmlspecialchars((string) $order['phone'], ENT_QUOTES, 'UTF-8') . '</div>
                <div>' . htmlspecialchars((string) $order['product_title'], ENT_QUOTES, 'UTF-8') . ' x ' . (int) $order['count'] . ', total ' . htmlspecialchars((string) $order['total_sum'], ENT_QUOTES, 'UTF-8') . '</div>
                <div>Spam: ' . ((int) $order['is_spam'] === 1 ? 'yes' : 'no') . '</div>
                <button type="submit">Delete order</button>
            </form>';
        }
        $html .= '</section>';

        $html .= '</main></body></html>';

        return $html;
    }

    private function renderMessages(array $errors, string $success): string
    {
        $html = '';
        foreach ($errors as $error) {
            $html .= '<div class="msg error">' . htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        if ($success !== '') {
            $html .= '<div class="msg success">' . htmlspecialchars($success, ENT_QUOTES, 'UTF-8') . '</div>';
        }
        return $html;
    }

    private function ensureSessionToken(array &$session): void
    {
        if (!isset($session['razom_csrf_token']) || !is_string($session['razom_csrf_token']) || $session['razom_csrf_token'] === '') {
            $session['razom_csrf_token'] = bin2hex(random_bytes(16));
        }
    }

    private function validateCsrf(array $post, array $session): bool
    {
        if (!isset($post['csrf_token']) || !is_string($post['csrf_token'])) {
            return false;
        }
        if (!isset($session['razom_csrf_token']) || !is_string($session['razom_csrf_token'])) {
            return false;
        }
        return hash_equals($session['razom_csrf_token'], $post['csrf_token']);
    }

    private function isAuthenticated(array $session): bool
    {
        return isset($session['razom_admin_user_id']) && (int) $session['razom_admin_user_id'] > 0;
    }

    private function baseStyles(): string
    {
        return '<style>
            body{font-family:Arial,sans-serif;background:#f5f7fb;color:#111;margin:0}
            .wrap{max-width:560px;margin:32px auto;background:#fff;padding:24px;border-radius:12px}
            .wrap.wide{max-width:980px}
            section{margin-top:24px;padding-top:16px;border-top:1px solid #e6e8ef}
            form{display:grid;gap:12px;margin:12px 0}
            form.inline{display:flex;align-items:center;gap:8px}
            .card{padding:12px;border:1px solid #e4e6ed;border-radius:10px}
            label{display:grid;gap:6px;font-size:14px}
            input,textarea,button{font:inherit}
            input,textarea{padding:8px;border:1px solid #ccd2e0;border-radius:8px}
            button{padding:8px 12px;border:0;border-radius:8px;background:#2158d9;color:#fff;cursor:pointer}
            .msg{padding:10px;border-radius:8px;margin:6px 0}
            .msg.error{background:#ffefef;color:#9b1c1c}
            .msg.success{background:#ecfdf3;color:#065f46}
            .hint{color:#606b85}
        </style>';
    }
}

<?php

declare(strict_types=1);

//require dirname(__DIR__) . '/vendor/autoload.php';
require './vendor/autoload.php';

use Wpdew\Order\Razom\Storage;

session_start();

$storage = new Storage(__DIR__ . '/razom-data');
$pdo = $storage->db();

if (!isset($_SESSION['razom_csrf']) || !is_string($_SESSION['razom_csrf']) || $_SESSION['razom_csrf'] === '') {
    $_SESSION['razom_csrf'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['razom_csrf'];

if (!isset($_SESSION['razom_admin_user_id'])) {
    $_SESSION['razom_admin_user_id'] = 0;
}

$errors = [];
$success = '';
$activeTab = isset($_GET['tab']) ? (string) $_GET['tab'] : 'products-tab';
if (isset($_POST['active_tab']) && is_string($_POST['active_tab']) && $_POST['active_tab'] !== '') {
    $activeTab = $_POST['active_tab'];
}

if (isset($_GET['msg']) && is_string($_GET['msg']) && $_GET['msg'] !== '') {
    if (isset($_GET['type']) && $_GET['type'] === 'error') {
        $errors[] = $_GET['msg'];
    } else {
        $success = $_GET['msg'];
    }
}

$redirect = static function (string $tab, string $message, string $type = 'success'): void {
    $query = http_build_query([
        'tab' => $tab,
        'msg' => $message,
        'type' => $type,
    ]);
    header('Location: admin.php?' . $query);
    exit;
};

$uploadProductImage = static function (array $file): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Не вдалося завантажити файл.');
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 3 * 1024 * 1024) {
        throw new RuntimeException('Максимальний розмір зображення: 3MB.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    if (!$mime || !isset($allowed[$mime])) {
        throw new RuntimeException('Дозволені формати: JPG, PNG, WEBP, GIF.');
    }

    $uploadDirAbs = __DIR__ . '/razom-data/uploads';
    if (!is_dir($uploadDirAbs)) {
        mkdir($uploadDirAbs, 0775, true);
    }

    $filename = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $destination = $uploadDirAbs . '/' . $filename;
    if (!move_uploaded_file($tmpName, $destination)) {
        throw new RuntimeException('Не вдалося зберегти файл.');
    }

    return 'razom-data/uploads/' . $filename;
};

$isAuth = (int) $_SESSION['razom_admin_user_id'] > 0;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (!isset($_POST['csrf_token']) || !is_string($_POST['csrf_token']) || !hash_equals($csrf, $_POST['csrf_token'])) {
        $errors[] = 'Invalid CSRF token.';
    } else {
        $action = isset($_POST['action']) ? (string) $_POST['action'] : '';

        if ($action === 'login') {
            $identifier = trim((string) ($_POST['identifier'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $adminId = $storage->verifyAdmin($identifier, $password);
            if ($adminId === null) {
                $errors[] = 'Невірний логін або пароль.';
            } else {
                $_SESSION['razom_admin_user_id'] = $adminId;
                $redirect('products-tab', 'Успішний вхід у систему.');
            }
        } elseif ($action === 'logout') {
            $_SESSION['razom_admin_user_id'] = 0;
            $redirect('products-tab', 'Ви вийшли з системи.');
        } elseif (!$isAuth) {
            $errors[] = 'Потрібна авторизація.';
        } elseif ($action === 'update_integration') {
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['integration_name'] ?? ''));
            $enabled = isset($_POST['is_enabled']) && $_POST['is_enabled'] === '1';

            $settings = [];
            if ($name === 'internal_orders') {
                $settings = [];
            } elseif ($name === 'google_sheets') {
                $settings = ['url' => trim((string) ($_POST['url'] ?? ''))];
            } elseif ($name === 'telegram') {
                $settings = [
                    'token' => trim((string) ($_POST['token'] ?? '')),
                    'chat_id' => trim((string) ($_POST['chat_id'] ?? '')),
                    'spam_chat_id' => trim((string) ($_POST['spam_chat_id'] ?? '')),
                ];
            } elseif ($name === 'email') {
                $settings = ['email' => trim((string) ($_POST['email'] ?? ''))];
            } elseif ($name === 'lp_crm') {
                $settings = [
                    'token' => trim((string) ($_POST['token'] ?? '')),
                    'address' => trim((string) ($_POST['address'] ?? '')),
                    'office' => trim((string) ($_POST['office'] ?? '1')),
                ];
            } elseif ($name === 'salesdrive') {
                $settings = [
                    'token' => trim((string) ($_POST['token'] ?? '')),
                    'sources' => trim((string) ($_POST['sources'] ?? '')),
                ];
            } elseif ($name === 'keycrm') {
                $settings = [
                    'token' => trim((string) ($_POST['token'] ?? '')),
                    'sources' => trim((string) ($_POST['sources'] ?? '')),
                    'voronka' => trim((string) ($_POST['voronka'] ?? '')),
                ];
            } elseif ($name === 'ebash_crm') {
                $settings = [
                    'token' => trim((string) ($_POST['token'] ?? '')),
                    'address' => trim((string) ($_POST['address'] ?? '')),
                    'office' => trim((string) ($_POST['office'] ?? '1')),
                ];
            } elseif ($name === 'keepin_crm') {
                $settings = ['token' => trim((string) ($_POST['token'] ?? ''))];
            } elseif ($name === 'magnetstore') {
                $settings = [
                    'token' => trim((string) ($_POST['token'] ?? '')),
                    'tenant' => trim((string) ($_POST['tenant'] ?? '')),
                ];
            } elseif ($name === 'voiptime') {
                $settings = [
                    'api_key' => trim((string) ($_POST['api_key'] ?? '')),
                    'crm_url' => trim((string) ($_POST['crm_url'] ?? '')),
                    'shop_id' => trim((string) ($_POST['shop_id'] ?? '1')),
                    'project_id' => trim((string) ($_POST['project_id'] ?? '1')),
                ];
            } elseif ($name === 'bayer_stat') {
                $settings = ['url' => trim((string) ($_POST['url'] ?? ''))];
            }

            $storage->updateIntegration($id, $enabled, $settings);
            $redirect('integrations-tab', 'Інтеграцію оновлено.');
        } elseif ($action === 'add_blocked_ip') {
            $ip = trim((string) ($_POST['ip_address'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            if ($ip === '') {
                $errors[] = 'Вкажіть IP адресу.';
            } else {
                $storage->addBlockedIp($ip, $description);
                $redirect('blocked-ips-tab', 'IP адресу заблоковано.');
            }
        } elseif ($action === 'delete_blocked_ip') {
            $storage->deleteBlockedIp((int) ($_POST['id'] ?? 0));
            $redirect('blocked-ips-tab', 'IP адресу розблоковано.');
        } elseif ($action === 'delete_order') {
            $storage->deleteOrder((int) ($_POST['id'] ?? 0));
            $redirect('orders-tab', 'Замовлення видалено.');
        } elseif ($action === 'add_product') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $oldPrice = (float) ($_POST['old_price'] ?? 0);
            $newPrice = (float) ($_POST['new_price'] ?? 0);
            $image = trim((string) ($_POST['image'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $isRazom = isset($_POST['is_razom']) ? 1 : 0;
            $sortOrder = (int) ($_POST['sort_order'] ?? 0);
            $uploadedImage = $uploadProductImage($_FILES['image_upload'] ?? []);
            if ($uploadedImage !== null) {
                $image = $uploadedImage;
            }

            if ($name === '' || $image === '') {
                $errors[] = 'Для товару обовʼязкові назва та зображення.';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO upsale_products (name, old_price, new_price, image, description, is_active, is_razom, sort_order, created_at, updated_at)
                     VALUES (:name, :old_price, :new_price, :image, :description, :is_active, :is_razom, :sort_order, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
                );
                $stmt->execute([
                    ':name' => $name,
                    ':old_price' => $oldPrice,
                    ':new_price' => $newPrice,
                    ':image' => $image,
                    ':description' => $description,
                    ':is_active' => $isActive,
                    ':is_razom' => $isRazom,
                    ':sort_order' => $sortOrder,
                ]);
                $redirect('products-tab', 'Товар додано.');
            }
        } elseif ($action === 'update_product') {
            $originalId = (int) ($_POST['original_id'] ?? 0);
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $oldPrice = (float) ($_POST['old_price'] ?? 0);
            $newPrice = (float) ($_POST['new_price'] ?? 0);
            $image = trim((string) ($_POST['image'] ?? ''));
            $currentImage = trim((string) ($_POST['current_image'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $isRazom = isset($_POST['is_razom']) ? 1 : 0;
            $sortOrder = (int) ($_POST['sort_order'] ?? 0);
            $uploadedImage = $uploadProductImage($_FILES['image_upload'] ?? []);
            if ($uploadedImage !== null) {
                $image = $uploadedImage;
            } elseif ($image === '') {
                $image = $currentImage;
            }

            $duplicateProduct = false;
            if ($id > 0 && $id !== $originalId) {
                $duplicateStmt = $pdo->prepare('SELECT id FROM upsale_products WHERE id = :id LIMIT 1');
                $duplicateStmt->execute([':id' => $id]);
                $duplicateProduct = $duplicateStmt->fetchColumn();
            }

            if ($originalId <= 0 || $id <= 0 || $name === '' || $image === '') {
                $errors[] = 'Невірні дані для оновлення товару.';
            } elseif ($duplicateProduct !== false) {
                $errors[] = 'Товар з таким ID вже існує.';
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE upsale_products
                     SET id = :id, name = :name, old_price = :old_price, new_price = :new_price, image = :image, description = :description,
                         is_active = :is_active, is_razom = :is_razom, sort_order = :sort_order, updated_at = CURRENT_TIMESTAMP
                     WHERE id = :original_id'
                );
                $stmt->execute([
                    ':id' => $id,
                    ':original_id' => $originalId,
                    ':name' => $name,
                    ':old_price' => $oldPrice,
                    ':new_price' => $newPrice,
                    ':image' => $image,
                    ':description' => $description,
                    ':is_active' => $isActive,
                    ':is_razom' => $isRazom,
                    ':sort_order' => $sortOrder,
                ]);
                $redirect('products-tab', 'Товар оновлено.');
            }
        } elseif ($action === 'delete_product') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM upsale_products WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $redirect('products-tab', 'Товар видалено.');
            }
        } elseif ($action === 'update_admin') {
            $admin = $storage->getCurrentAdmin();
            if (!$admin) {
                $errors[] = 'Адміністратора не знайдено.';
            } else {
                $nickname = trim((string) ($_POST['nickname'] ?? ''));
                $email = trim((string) ($_POST['email'] ?? ''));
                $telegram = trim((string) ($_POST['telegram'] ?? ''));
                $instagram = trim((string) ($_POST['instagram'] ?? ''));
                $newPassword = trim((string) ($_POST['new_password'] ?? ''));

                if ($nickname === '' || $email === '') {
                    $errors[] = 'Логін та email є обовʼязковими.';
                } else {
                    $storage->updateAdminCredentials((int) $admin['id'], $nickname, $email, $newPassword, $telegram, $instagram);
                    $redirect('admin-tab', 'Профіль адміністратора оновлено.');
                }
            }
        }
    }
}

$isAuth = (int) $_SESSION['razom_admin_user_id'] > 0;
$integrations = $isAuth ? $storage->getIntegrations() : [];
$blockedIps = $isAuth ? $storage->getBlockedIps() : [];
$orders = $isAuth ? $storage->getOrders(100, 0) : [];
$admin = $isAuth ? $storage->getCurrentAdmin() : null;
$products = [];
if ($isAuth) {
    $productsStmt = $pdo->query(
        'SELECT id, name, old_price, new_price, image, description, is_active, is_razom, sort_order
         FROM upsale_products
         ORDER BY sort_order ASC, id ASC'
    );
    $products = $productsStmt->fetchAll();
}

$h = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
?>
<!doctype html>
<html lang="uk">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Razom Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f4f7fb; color: #1b1f24; margin: 0; }
        .auth-card .row{display: grid;grid-template-columns: 1fr;gap: 12px;}
		.container { max-width: 1080px; margin: 24px auto; padding: 0 16px 32px; }
        .card { background: #fff; border-radius: 12px; border: 1px solid #d9e0ea; padding: 16px; margin-bottom: 16px; }
        .card-header { background: #fff; border-radius: 12px; border: 1px solid #d9e0ea; padding: 10px 15px 10px 20px; margin-bottom: 16px; }
        .admin-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
        .admin-title { margin: 0; font-size: 20px; }
        .admin-header-actions { margin-top: 0; }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 0; }
        button, .btn { border: 0; border-radius: 8px; padding: 10px 14px; background: #0f62fe; color: #fff; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; font-size: 14px; }
        .danger { background: #d92d20; }
        .secondary { background: #475467; }
        .muted { color: #667085; font-size: 13px; }
        .message { border-radius: 8px; padding: 10px; margin-bottom: 12px; }
        .message.error { background: #ffe4e2; color: #8b1c13; border: 1px solid #ffcdc8; }
        .message.success { background: #e8f7ee; color: #155724; border: 1px solid #c7ead3; }
        .tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 12px; }
        .tab-btn { background: #e8eef9; color: #23314d; border: none; cursor: pointer; padding: 8px 16px; border-radius: 8px; font-size: 14px; font-weight: 500; }
        .tab-btn.active { background: #0f62fe; color: #fff; }
        .tab-panel { display: none; }
        .tab-panel.active { display: block; }
        .row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        label { display: block; font-size: 14px; margin-bottom: 4px; }
        input[type="text"], input[type="password"], input[type="email"], input[type="number"], input[type="file"], textarea { width: 100%; box-sizing: border-box; border: 1px solid #c8d3e3; border-radius: 8px; padding: 10px; background:#fff; }
        input[type="file"] { padding: 8px; }
        .field-with-toggle { position: relative; }
        .field-with-toggle input { padding-right: 100px; }
        .toggle-visibility-btn { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); background: transparent; border: none; color: #6b7280; cursor: pointer; padding: 4px 12px; font-size: 13px; }
        .integrations-grid { display: grid; grid-template-columns: 1fr; gap: 16px; margin-top: 20px; }
        .compact-card { padding: 20px; margin-bottom: 0; }
        .integration-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
        .preview { width: 64px; height: 64px; object-fit: cover; border-radius: 8px; border: 1px solid #d0d7e2; }
        .modal-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.6); display: none; align-items: center; justify-content: center; z-index: 999; }
        .modal-backdrop.open { display: flex; }
        .modal-card { width: min(980px, 94vw); max-height: 92vh; overflow: auto; background: #fff; border-radius: 12px; border: 1px solid #d9e0ea; padding: 16px; padding-bottom: 30px; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
        .modal-header-actions { display: flex; align-items: center; gap: 8px; }
        .product-main-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 14px; }
        .product-left-column { display: flex; flex-direction: column; gap: 14px; min-width: 0; }
        .product-main-row > div { min-width: 0; }
        .edit-image-preview { margin-top: 2px; }
        .product-modal-footer { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 20px; }
        .checkbox-line { display: flex; align-items: center; gap: 8px; margin-top: 8px; }
        .pagination { display: flex; gap: 6px; align-items: center; justify-content: center; margin-top: 20px; flex-wrap: wrap; }
        .pagination .pagination-btn { padding: 6px 12px; background: #e8eef9; color: #23314d; border-radius: 6px; font-weight: 500; text-decoration: none; }
        .pagination .pagination-btn.active { background: #0f62fe; color: #fff; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border-bottom: 1px solid #e4e7ec; padding: 10px; text-align: left; vertical-align: top; }
        .inline { display: inline-block; }
        code { background: #f4f5f7; padding: 2px 6px; border-radius: 4px; font-family: "Courier New", monospace; font-size: 13px; }
        .status-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 12px; background: #ddf4dd; color: #1f6a1f; }
        .auth-card { max-width: 460px; margin: 0 auto; }
        @media (min-width: 1024px) { .integrations-grid { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 780px) {
            .row { grid-template-columns: 1fr; }
            .product-main-row { grid-template-columns: 1fr; }
            table, thead, tbody, tr, td, th { display: block; }
            tr { border: 1px solid #e4e7ec; margin-bottom: 12px; border-radius: 10px; }
            th { display: none; }
            td { border: 0; padding: 8px 10px; }
        }
    </style>
</head>
<body>
<div class="container">
    <?php if ($isAuth): ?>
    <div class="card-header admin-header">
        <h1 class="admin-title">Панель Razom</h1>
        <div class="actions admin-header-actions">
            <button type="button" id="open-create-modal"><i class="fas fa-plus" style="padding-right:10px;"></i>Додати товар</button>
            <form method="post" class="inline">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                <input type="hidden" name="action" value="logout">
                <button class="secondary" type="submit"><i class="fas fa-sign-out-alt" style="padding-right:10px;"></i>Вийти</button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="message error"><?= $h($error); ?></div>
    <?php endforeach; ?>
    <?php if ($success !== ''): ?>
        <div class="message success"><?= $h($success); ?></div>
    <?php endif; ?>

    <?php if (!$isAuth): ?>
        <div class="card auth-card">
            <h2 style="text-align:center;">Вхід в адмінку</h2>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                <input type="hidden" name="action" value="login">
                <div class="row">
                    <div>
                        <label for="identifier">Логін або Email</label>
                        <input id="identifier" type="text" name="identifier" required>
                    </div>
                    <div>
                        <label for="password">Пароль</label>
                        <input id="password" type="password" name="password" required>
                    </div>
                </div>
                <div class="actions" style="margin-top:12px;">
                    <button type="submit" style="min-width:200px;margin:0 auto;"><i class="fas fa-sign-in-alt" style="padding-right:10px;"></i>Увійти</button>
                </div>
            </form>
            <p class="muted" style="text-align:right;margin-bottom:0;">Razom Admin v1.2.0</p>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="tabs">
                <button class="tab-btn" type="button" data-tab-target="products-tab">Товари</button>
                <button class="tab-btn" type="button" data-tab-target="integrations-tab">Інтеграції</button>
                <button class="tab-btn" type="button" data-tab-target="orders-tab">Замовлення</button>
                <button class="tab-btn" type="button" data-tab-target="blocked-ips-tab">Блок IP</button>
                <button class="tab-btn" type="button" data-tab-target="admin-tab">Профіль</button>
            </div>

            <div id="products-tab" class="tab-panel">
                <h2>Товари</h2>
                <?php if (!$products): ?>
                    <p class="muted">Поки немає товарів.</p>
                <?php else: ?>
                    <table>
                        <thead>
                        <tr>
                            <th>ID</th>
                            <th>Фото</th>
                            <th>Назва</th>
                            <th>Ціни</th>
                            <th>Статус</th>
                            <th>Sort</th>
                            <th>Опис</th>
                            <th>Дії</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($products as $product): ?>
                            <tr>
                                <td>#<?= (int) $product['id']; ?></td>
                                <td>
                                    <img class="preview" src="<?= $h($product['image']); ?>" alt="<?= $h($product['name']); ?>">
                                </td>
                                <td><?= $h($product['name']); ?></td>
                                <td>
                                    <div><s><?= $h($product['old_price']); ?> грн</s></div>
                                    <strong><?= $h($product['new_price']); ?> грн</strong>
                                </td>
                                <td>
                                    <?php if ((int) $product['is_active'] === 1): ?><span class="status-badge">Допродаж</span><?php endif; ?>
                                    <?php if ((int) $product['is_razom'] === 1): ?><span class="status-badge" style="margin-left:4px;">Разом</span><?php endif; ?>
                                </td>
                                <td><?= (int) $product['sort_order']; ?></td>
                                <td style="min-width:100px;">
                                    <button
                                        type="button"
                                        class="secondary js-open-edit"
                                        data-id="<?= (int) $product['id']; ?>"
                                        data-name="<?= $h($product['name']); ?>"
                                        data-image="<?= $h($product['image']); ?>"
                                        data-old-price="<?= $h($product['old_price']); ?>"
                                        data-new-price="<?= $h($product['new_price']); ?>"
                                        data-sort-order="<?= (int) $product['sort_order']; ?>"
                                        data-description="<?= $h($product['description'] ?? ''); ?>"
                                        data-is-active="<?= (int) $product['is_active']; ?>"
                                        data-is-razom="<?= (int) $product['is_razom']; ?>"
                                    ><i class="fas fa-pen"></i></button>

                                    <form method="post" class="inline" style="margin-top:8px;" onsubmit="return confirm('Видалити товар разом із фото?');">
                                        <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                                        <input type="hidden" name="action" value="delete_product">
                                        <input type="hidden" name="active_tab" value="products-tab">
                                        <input type="hidden" name="id" value="<?= (int) $product['id']; ?>">
                                        <button class="danger" type="submit"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div id="integrations-tab" class="tab-panel">
                <h2>Інтеграції</h2>
                <p class="muted">Налаштуйте інтеграції з CRM-системами та сервісами.</p>
                <div class="integrations-grid">
                    <?php foreach ($integrations as $integration): ?>
                        <?php
                        $settings = is_array($integration['settings']) ? $integration['settings'] : [];
                        $name = (string) $integration['integration_name'];
                        $enabled = (int) $integration['is_enabled'] === 1;
                        ?>
                        <div class="card compact-card">
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                                <input type="hidden" name="action" value="update_integration">
                                <input type="hidden" name="active_tab" value="integrations-tab">
                                <input type="hidden" name="id" value="<?= (int) $integration['id']; ?>">
                                <input type="hidden" name="integration_name" value="<?= $h($name); ?>">

                                <div class="integration-header">
                                    <h3 style="margin:0;"><?= $h($integration['integration_label']); ?></h3>
                                    <label style="display:flex;align-items:center;gap:8px;margin:0;">
                                        <input type="checkbox" name="is_enabled" value="1" <?= $enabled ? 'checked' : ''; ?>> Активно
                                    </label>
                                </div>

                                <?php if ($name === 'internal_orders'): ?>
                                    <p class="muted" style="margin:0;">Збереження всіх замовлень у внутрішню БД.</p>
                                <?php elseif ($name === 'google_sheets' || $name === 'bayer_stat'): ?>
                                    <label>URL</label>
                                    <input type="text" name="url" value="<?= $h($settings['url'] ?? ''); ?>">
                                <?php elseif ($name === 'telegram'): ?>
                                    <label>Bot Token</label>
                                    <div class="field-with-toggle">
                                        <input class="password-field" type="password" name="token" value="<?= $h($settings['token'] ?? ''); ?>">
                                        <button class="toggle-visibility-btn" type="button" onclick="togglePasswordVisibility(this)">Показати</button>
                                    </div>
                                    <label style="margin-top:12px;">Chat ID</label>
                                    <input type="text" name="chat_id" value="<?= $h($settings['chat_id'] ?? ''); ?>">
                                    <label style="margin-top:12px;">Spam Chat ID</label>
                                    <input type="text" name="spam_chat_id" value="<?= $h($settings['spam_chat_id'] ?? ''); ?>">
                                <?php elseif ($name === 'email'): ?>
                                    <label>Email</label>
                                    <input type="email" name="email" value="<?= $h($settings['email'] ?? ''); ?>">
                                <?php elseif ($name === 'lp_crm' || $name === 'ebash_crm'): ?>
                                    <label>API Token</label>
                                    <div class="field-with-toggle">
                                        <input class="password-field" type="password" name="token" value="<?= $h($settings['token'] ?? ''); ?>">
                                        <button class="toggle-visibility-btn" type="button" onclick="togglePasswordVisibility(this)">Показати</button>
                                    </div>
                                    <label style="margin-top:12px;">Address</label>
                                    <input type="text" name="address" value="<?= $h($settings['address'] ?? ''); ?>">
                                    <label style="margin-top:12px;">Office</label>
                                    <input type="text" name="office" value="<?= $h($settings['office'] ?? '1'); ?>">
                                <?php elseif ($name === 'salesdrive'): ?>
                                    <label>Token</label>
                                    <div class="field-with-toggle">
                                        <input class="password-field" type="password" name="token" value="<?= $h($settings['token'] ?? ''); ?>">
                                        <button class="toggle-visibility-btn" type="button" onclick="togglePasswordVisibility(this)">Показати</button>
                                    </div>
                                    <label style="margin-top:12px;">Sources URL</label>
                                    <input type="text" name="sources" value="<?= $h($settings['sources'] ?? ''); ?>">
                                <?php elseif ($name === 'keycrm'): ?>
                                    <label>Token</label>
                                    <div class="field-with-toggle">
                                        <input class="password-field" type="password" name="token" value="<?= $h($settings['token'] ?? ''); ?>">
                                        <button class="toggle-visibility-btn" type="button" onclick="togglePasswordVisibility(this)">Показати</button>
                                    </div>
                                    <label style="margin-top:12px;">Source ID</label>
                                    <input type="text" name="sources" value="<?= $h($settings['sources'] ?? ''); ?>">
                                    <label style="margin-top:12px;">Pipeline ID (optional)</label>
                                    <input type="text" name="voronka" value="<?= $h($settings['voronka'] ?? ''); ?>">
                                <?php elseif ($name === 'keepin_crm'): ?>
                                    <label>Token</label>
                                    <div class="field-with-toggle">
                                        <input class="password-field" type="password" name="token" value="<?= $h($settings['token'] ?? ''); ?>">
                                        <button class="toggle-visibility-btn" type="button" onclick="togglePasswordVisibility(this)">Показати</button>
                                    </div>
                                <?php elseif ($name === 'magnetstore'): ?>
                                    <label>Token</label>
                                    <div class="field-with-toggle">
                                        <input class="password-field" type="password" name="token" value="<?= $h($settings['token'] ?? ''); ?>">
                                        <button class="toggle-visibility-btn" type="button" onclick="togglePasswordVisibility(this)">Показати</button>
                                    </div>
                                    <label style="margin-top:12px;">Tenant</label>
                                    <input type="text" name="tenant" value="<?= $h($settings['tenant'] ?? ''); ?>">
                                <?php elseif ($name === 'voiptime'): ?>
                                    <label>API Key</label>
                                    <div class="field-with-toggle">
                                        <input class="password-field" type="password" name="api_key" value="<?= $h($settings['api_key'] ?? ''); ?>">
                                        <button class="toggle-visibility-btn" type="button" onclick="togglePasswordVisibility(this)">Показати</button>
                                    </div>
                                    <label style="margin-top:12px;">CRM URL</label>
                                    <input type="text" name="crm_url" value="<?= $h($settings['crm_url'] ?? ''); ?>">
                                    <label style="margin-top:12px;">Shop ID</label>
                                    <input type="text" name="shop_id" value="<?= $h($settings['shop_id'] ?? '1'); ?>">
                                    <label style="margin-top:12px;">Project ID</label>
                                    <input type="text" name="project_id" value="<?= $h($settings['project_id'] ?? '1'); ?>">
                                <?php endif; ?>

                                <div class="actions" style="margin-top:12px;">
                                    <button type="submit"><i class="fas fa-save" style="padding-right:10px;"></i>Зберегти</button>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div id="orders-tab" class="tab-panel">
                <h2>Замовлення</h2>
                <p class="muted">Останні 100 замовлень.</p>
                <?php if (!$orders): ?>
                    <p class="muted">Поки немає замовлень.</p>
                <?php else: ?>
                    <table>
                        <thead>
                        <tr>
                            <th>ID</th>
                            <th>Дата</th>
                            <th>Клієнт</th>
                            <th>Телефон</th>
                            <th>Товар</th>
                            <th>Сума</th>
                            <th>Статус</th>
                            <th>Дії</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($orders as $order): ?>
                            <tr style="<?= ((int) $order['is_spam'] === 1) ? 'background-color:#ffebee;' : ''; ?>">
                                <td>#<?= (int) $order['id']; ?></td>
                                <td><span class="muted"><?= $h($order['created_at']); ?></span></td>
                                <td><?= $h($order['name']); ?></td>
                                <td><?= $h($order['phone']); ?></td>
                                <td><?= $h($order['product_title']); ?> <span class="muted">x<?= (int) $order['count']; ?></span></td>
                                <td><strong><?= $h($order['total_sum']); ?> грн</strong></td>
                                <td>
                                    <?php if ((int) $order['is_spam'] === 1): ?>
                                        <span class="status-badge" style="background:#f44336;color:#fff;">Спам</span>
                                    <?php else: ?>
                                        <span class="status-badge">Нове</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button
                                        type="button"
                                        class="secondary js-view-order"
                                        data-id="<?= (int) $order['id']; ?>"
                                        data-created-at="<?= $h($order['created_at'] ?? ''); ?>"
                                        data-name="<?= $h($order['name'] ?? ''); ?>"
                                        data-phone="<?= $h($order['phone'] ?? ''); ?>"
                                        data-product-title="<?= $h($order['product_title'] ?? ''); ?>"
                                        data-product-price="<?= $h($order['product_price'] ?? ''); ?>"
                                        data-count="<?= (int) ($order['count'] ?? 0); ?>"
                                        data-total-sum="<?= $h($order['total_sum'] ?? ''); ?>"
                                        data-comment="<?= $h($order['comment'] ?? ''); ?>"
                                        data-payment="<?= $h($order['payment'] ?? ''); ?>"
                                        data-delivery="<?= $h($order['delivery'] ?? ''); ?>"
                                        data-delivery-adress="<?= $h($order['delivery_adress'] ?? ''); ?>"
                                        data-ip="<?= $h($order['ip_address'] ?? ''); ?>"
                                        data-user-agent="<?= $h($order['user_agent'] ?? ''); ?>"
                                        data-utm-source="<?= $h($order['utm_source'] ?? ''); ?>"
                                        data-utm-medium="<?= $h($order['utm_medium'] ?? ''); ?>"
                                        data-utm-campaign="<?= $h($order['utm_campaign'] ?? ''); ?>"
                                        data-utm-term="<?= $h($order['utm_term'] ?? ''); ?>"
                                        data-utm-content="<?= $h($order['utm_content'] ?? ''); ?>"
                                        data-upsells="<?= $h($order['upsells'] ?? ''); ?>"
                                    ><i class="fas fa-eye"></i></button>

                                    <form method="post" class="inline" onsubmit="return confirm('Видалити замовлення?');">
                                        <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                                        <input type="hidden" name="action" value="delete_order">
                                        <input type="hidden" name="active_tab" value="orders-tab">
                                        <input type="hidden" name="id" value="<?= (int) $order['id']; ?>">
                                        <button class="danger" type="submit"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div id="blocked-ips-tab" class="tab-panel">
                <h2>Блокування IP адрес</h2>
                <div class="card" style="margin-bottom:16px;">
                    <h3>Додати IP адресу до блоку</h3>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                        <input type="hidden" name="action" value="add_blocked_ip">
                        <input type="hidden" name="active_tab" value="blocked-ips-tab">
                        <div class="row">
                            <div>
                                <label>IP адреса</label>
                                <input type="text" name="ip_address" required placeholder="134.249.248.30">
                            </div>
                            <div>
                                <label>Опис (опціонально)</label>
                                <input type="text" name="description" placeholder="Причина блокування">
                            </div>
                        </div>
                        <div class="actions" style="margin-top:12px;">
                            <button type="submit"><i class="fas fa-ban" style="padding-right:10px;"></i>Заблокувати IP</button>
                        </div>
                    </form>
                </div>
                <?php if (!$blockedIps): ?>
                    <p class="muted">Поки немає заблокованих IP адрес.</p>
                <?php else: ?>
                    <table>
                        <thead>
                        <tr><th>ID</th><th>IP адреса</th><th>Опис</th><th>Дата блокування</th><th>Дії</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($blockedIps as $ip): ?>
                            <tr>
                                <td>#<?= (int) $ip['id']; ?></td>
                                <td><code><?= $h($ip['ip_address']); ?></code></td>
                                <td><?= $h($ip['description'] ?? '-'); ?></td>
                                <td><span class="muted"><?= $h($ip['created_at']); ?></span></td>
                                <td>
                                    <form method="post" class="inline" onsubmit="return confirm('Розблокувати IP адресу?');">
                                        <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                                        <input type="hidden" name="action" value="delete_blocked_ip">
                                        <input type="hidden" name="active_tab" value="blocked-ips-tab">
                                        <input type="hidden" name="id" value="<?= (int) $ip['id']; ?>">
                                        <button class="danger" type="submit"><i class="fas fa-unlock"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <div id="admin-tab" class="tab-panel">
                <h2>Профіль адміністратора</h2>
                <?php if ($admin): ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                        <input type="hidden" name="action" value="update_admin">
                        <input type="hidden" name="active_tab" value="admin-tab">
                        <div class="row">
                            <div>
                                <label>Логін</label>
                                <input type="text" name="nickname" value="<?= $h($admin['nickname']); ?>" required>
                            </div>
                            <div>
                                <label>Email</label>
                                <input type="email" name="email" value="<?= $h($admin['email']); ?>" required>
                            </div>
                        </div>
                        <div class="row" style="margin-top:12px;">
                            <div>
                                <label>Telegram</label>
                                <input type="text" name="telegram" value="<?= $h($admin['telegram'] ?? ''); ?>">
                            </div>
                            <div>
                                <label>Instagram</label>
                                <input type="text" name="instagram" value="<?= $h($admin['instagram'] ?? ''); ?>">
                            </div>
                        </div>
                        <div style="margin-top:12px;">
                            <label>Новий пароль (необовʼязково)</label>
                            <input type="password" name="new_password" placeholder="Залиште порожнім, щоб не змінювати">
                        </div>
                        <div class="actions" style="margin-top:12px;">
                            <button type="submit"><i class="fas fa-save" style="padding-right:10px;"></i>Зберегти профіль</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

            <div class="modal-backdrop" id="create-modal">
                <div class="modal-card">
                    <div class="modal-header">
                        <h3>Додати товар</h3>
                        <div class="modal-header-actions">
                            <button type="submit" form="create-product-form"><i class="fas fa-check"></i> Створити</button>
                            <button type="button" class="secondary js-close-modal"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                    <form id="create-product-form" method="post" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                        <input type="hidden" name="action" value="add_product">
                        <input type="hidden" name="active_tab" value="products-tab">

                        <div class="row">
                            <div>
                                <label>Стара ціна</label>
                                <input type="number" name="old_price" value="0" min="0" step="0.01" required>
                            </div>
                            <div>
                                <label>Нова ціна</label>
                                <input type="number" name="new_price" min="0.01" step="0.01" required>
                            </div>
                            <div>
                                <label>Порядок</label>
                                <input type="number" name="sort_order" value="0" min="0" step="1">
                            </div>
                        </div>
                        <div class="product-main-row">
                            <div class="product-left-column">
                                <div>
                                    <label>Назва</label>
                                    <input type="text" name="name" required>
                                </div>
                                <div>
                                    <label>Фото (URL/шлях)</label>
                                    <input type="text" name="image" placeholder="https://... або images/up1.webp">
                                </div>
                                <div>
                                    <label>Завантажити фото</label>
                                    <input type="file" name="image_upload" id="create-image-upload" accept="image/*">
                                </div>
                            </div>
                            <div>
                                <label>Опис</label>
                                <textarea name="description" rows="8"></textarea>
                            </div>
                        </div>

                        <div class="product-modal-footer">
                            <div>
                                <div class="checkbox-line">
                                    <input id="modal_create_razom" type="checkbox" name="is_razom" checked>
                                    <label for="modal_create_razom">Активний разом</label>
                                </div>
                                <div class="checkbox-line">
                                    <input id="modal_create_active" type="checkbox" name="is_active" checked>
                                    <label for="modal_create_active">Активний допродаж</label>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="modal-backdrop" id="edit-modal">
                <div class="modal-card">
                    <div class="modal-header">
                        <h3>Редагувати товар</h3>
                        <div class="modal-header-actions">
                            <button type="submit" form="edit-form"><i class="fas fa-save"></i> Зберегти</button>
                            <button type="button" class="secondary js-close-modal"><i class="fas fa-times"></i></button>
                        </div>
                    </div>

                    <form method="post" id="edit-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $h($csrf); ?>">
                        <input type="hidden" name="action" value="update_product">
                        <input type="hidden" name="active_tab" value="products-tab">
                        <input type="hidden" name="original_id" id="edit-original-id" value="">
                        <input type="hidden" name="current_image" id="edit-current-image" value="">

                        <div class="row">
                            <div>
                                <label>ID товару</label>
                                <input type="number" name="id" id="edit-id" min="1" step="1" required>
                            </div>
                            <div>
                                <label>Порядок</label>
                                <input type="number" name="sort_order" id="edit-sort-order" min="0" step="1">
                            </div>
                            <div>
                                <label>Стара ціна</label>
                                <input type="number" name="old_price" id="edit-old-price" min="0" step="0.01" required>
                            </div>
                            <div>
                                <label>Нова ціна</label>
                                <input type="number" name="new_price" id="edit-new-price" min="0.01" step="0.01" required>
                            </div>
                        </div>
                        <div class="product-main-row">
                            <div class="product-left-column">
                                <div>
                                    <label>Назва</label>
                                    <input type="text" name="name" id="edit-name" required>
                                </div>
                                <div>
                                    <label>Фото (URL/шлях)</label>
                                    <input type="text" name="image" id="edit-image">
                                </div>
                                <div>
                                    <label>Завантажити нове фото</label>
                                    <input type="file" name="image_upload" id="edit-image-upload" accept="image/*">
                                </div>
                                <div class="edit-image-preview">
                                    <img id="edit-preview" class="preview" src="" alt="preview">
                                    <div class="muted" id="edit-image-path"></div>
                                </div>
                            </div>
                            <div>
                                <label>Опис</label>
                                <textarea name="description" rows="8" id="edit-description"></textarea>
                            </div>
                        </div>

                        <div class="product-modal-footer">
                            <div>
                                <div class="checkbox-line">
                                    <input id="edit-is-razom" type="checkbox" name="is_razom">
                                    <label for="edit-is-razom">Активний разом</label>
                                </div>
                                <div class="checkbox-line">
                                    <input id="edit-is-active" type="checkbox" name="is_active">
                                    <label for="edit-is-active">Активний допродаж</label>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="modal-backdrop" id="view-order-modal">
                <div class="modal-card" style="max-width: 760px;">
                    <div class="modal-header">
                        <h3>Перегляд замовлення <span id="view-order-id"></span></h3>
                        <div class="modal-header-actions">
                            <button type="button" class="secondary js-close-modal"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                    <div class="row">
                        <div>
                            <label>Дата</label>
                            <input type="text" id="view-created-at" readonly>
                        </div>
                        <div>
                            <label>Клієнт</label>
                            <input type="text" id="view-name" readonly>
                        </div>
                        <div>
                            <label>Телефон</label>
                            <input type="text" id="view-phone" readonly>
                        </div>
                        <div>
                            <label>IP</label>
                            <input type="text" id="view-ip" readonly>
                        </div>
                        <div>
                            <label>Товар</label>
                            <input type="text" id="view-product-title" readonly>
                        </div>
                        <div>
                            <label>Ціна / Кількість / Сума</label>
                            <input type="text" id="view-pricing" readonly>
                        </div>
                    </div>
                    <div style="margin-top: 12px;">
                        <label>Коментар</label>
                        <textarea id="view-comment" rows="3" readonly></textarea>
                    </div>
                    <div class="row" style="margin-top: 12px;">
                        <div>
                            <label>Оплата</label>
                            <input type="text" id="view-payment" readonly>
                        </div>
                        <div>
                            <label>Доставка</label>
                            <input type="text" id="view-delivery" readonly>
                        </div>
                    </div>
                    <div style="margin-top: 12px;">
                        <label>Адреса доставки</label>
                        <input type="text" id="view-delivery-adress" readonly>
                    </div>
                    <div style="margin-top: 12px;">
                        <label>UTM</label>
                        <textarea id="view-utms" rows="3" readonly></textarea>
                    </div>
                    <div style="margin-top: 12px;">
                        <label>Допродажі</label>
                        <div id="view-upsells" class="muted" style="padding:10px;border:1px solid #e4e7ec;border-radius:8px;min-height:44px;background:#fff;white-space:pre-line;"></div>
                    </div>
                    <div style="margin-top: 12px;">
                        <label>User-Agent</label>
                        <textarea id="view-user-agent" rows="2" readonly></textarea>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    (function () {
        var activeTab = <?= json_encode($activeTab); ?>;
        var tabButtons = document.querySelectorAll('.tab-btn[data-tab-target]');
        var tabPanels = document.querySelectorAll('.tab-panel');

        function activateTab(tabId) {
            tabButtons.forEach(function (btn) {
                var match = btn.getAttribute('data-tab-target') === tabId;
                btn.classList.toggle('active', match);
            });
            tabPanels.forEach(function (panel) {
                panel.classList.toggle('active', panel.id === tabId);
            });
        }

        if (tabButtons.length) {
            var found = false;
            tabButtons.forEach(function (btn) {
                if (btn.getAttribute('data-tab-target') === activeTab) {
                    found = true;
                }
                btn.addEventListener('click', function () {
                    activateTab(btn.getAttribute('data-tab-target'));
                });
            });
            activateTab(found ? activeTab : tabButtons[0].getAttribute('data-tab-target'));
        }
    })();

    function togglePasswordVisibility(button) {
        var input = button.parentElement.querySelector('.password-field');
        if (!input) return;
        if (input.type === 'password') {
            input.type = 'text';
            button.textContent = 'Сховати';
        } else {
            input.type = 'password';
            button.textContent = 'Показати';
        }
    }

    (function () {
        var createModal = document.getElementById('create-modal');
        var editModal = document.getElementById('edit-modal');
        var viewOrderModal = document.getElementById('view-order-modal');
        var openCreateBtn = document.getElementById('open-create-modal');

        function closeAll() {
            if (createModal) createModal.classList.remove('open');
            if (editModal) editModal.classList.remove('open');
            if (viewOrderModal) viewOrderModal.classList.remove('open');
        }

        if (openCreateBtn && createModal) {
            openCreateBtn.addEventListener('click', function () {
                var createForm = document.getElementById('create-product-form');
                if (createForm) createForm.reset();
                var createRazom = document.getElementById('modal_create_razom');
                var createActive = document.getElementById('modal_create_active');
                if (createRazom) createRazom.checked = true;
                if (createActive) createActive.checked = true;
                createModal.classList.add('open');
            });
        }

        var createForm = document.getElementById('create-product-form');
        if (createForm) {
            createForm.addEventListener('submit', function (event) {
                var imageUrl = createForm.querySelector('input[name="image"]');
                var imageUpload = document.getElementById('create-image-upload');
                var hasUrl = !!(imageUrl && imageUrl.value.trim() !== '');
                var hasFile = !!(imageUpload && imageUpload.files && imageUpload.files.length > 0);

                if (!hasUrl && !hasFile) {
                    if (imageUrl) {
                        imageUrl.setCustomValidity('Вкажіть URL фото або завантажте файл.');
                        imageUrl.reportValidity();
                    }
                    event.preventDefault();
                    return;
                }

                if (imageUrl) {
                    imageUrl.setCustomValidity('');
                }
            });
        }

        document.querySelectorAll('.js-close-modal').forEach(function (btn) {
            btn.addEventListener('click', closeAll);
        });

        [createModal, editModal, viewOrderModal].forEach(function (modal) {
            if (!modal) return;
            modal.addEventListener('click', function (event) {
                if (event.target === modal) {
                    closeAll();
                }
            });
        });

        document.querySelectorAll('.js-open-edit').forEach(function (button) {
            button.addEventListener('click', function () {
                if (!editModal) return;

                document.getElementById('edit-id').value = button.getAttribute('data-id') || '';
                document.getElementById('edit-original-id').value = button.getAttribute('data-id') || '';
                document.getElementById('edit-name').value = button.getAttribute('data-name') || '';
                document.getElementById('edit-old-price').value = button.getAttribute('data-old-price') || '';
                document.getElementById('edit-new-price').value = button.getAttribute('data-new-price') || '';
                document.getElementById('edit-sort-order').value = button.getAttribute('data-sort-order') || '0';
                document.getElementById('edit-description').value = button.getAttribute('data-description') || '';
                document.getElementById('edit-is-active').checked = (button.getAttribute('data-is-active') || '0') === '1';
                document.getElementById('edit-is-razom').checked = (button.getAttribute('data-is-razom') || '0') === '1';

                var imagePath = button.getAttribute('data-image') || '';
                document.getElementById('edit-image').value = imagePath;
                document.getElementById('edit-current-image').value = imagePath;
                document.getElementById('edit-preview').src = imagePath;
                document.getElementById('edit-image-path').textContent = imagePath;

                editModal.classList.add('open');
            });
        });

        document.querySelectorAll('.js-view-order').forEach(function (button) {
            button.addEventListener('click', function () {
                if (!viewOrderModal) return;

                var data = button.dataset;
                var idText = data.id ? ('#' + data.id) : '';
                document.getElementById('view-order-id').textContent = idText;
                document.getElementById('view-created-at').value = data.createdAt || '';
                document.getElementById('view-name').value = data.name || '';
                document.getElementById('view-phone').value = data.phone || '';
                document.getElementById('view-ip').value = data.ip || '';
                document.getElementById('view-product-title').value = data.productTitle || '';
                document.getElementById('view-pricing').value = (data.productPrice || '0') + ' грн / ' + (data.count || '0') + ' шт / ' + (data.totalSum || '0') + ' грн';
                document.getElementById('view-comment').value = data.comment || '';
                document.getElementById('view-payment').value = data.payment || '';
                document.getElementById('view-delivery').value = data.delivery || '';
                document.getElementById('view-delivery-adress').value = data.deliveryAdress || '';
                document.getElementById('view-user-agent').value = data.userAgent || '';

                var utmParts = [];
                if (data.utmSource) utmParts.push('utm_source: ' + data.utmSource);
                if (data.utmMedium) utmParts.push('utm_medium: ' + data.utmMedium);
                if (data.utmCampaign) utmParts.push('utm_campaign: ' + data.utmCampaign);
                if (data.utmTerm) utmParts.push('utm_term: ' + data.utmTerm);
                if (data.utmContent) utmParts.push('utm_content: ' + data.utmContent);
                document.getElementById('view-utms').value = utmParts.join('\n');

                var upsellsEl = document.getElementById('view-upsells');
                var upsellsRaw = data.upsells || '';
                var upsellsText = 'Немає';
                if (upsellsRaw) {
                    try {
                        var parsed = JSON.parse(upsellsRaw);
                        if (Array.isArray(parsed) && parsed.length) {
                            upsellsText = parsed.map(function (item) {
                                var nm = (item && item.name) ? item.name : '';
                                var pr = (item && item.price) ? item.price : '0';
                                var ct = (item && item.count) ? item.count : 1;
                                return '• ' + nm + ' — ' + pr + ' грн x' + ct;
                            }).join('\n');
                        }
                    } catch (e) {
                        upsellsText = upsellsRaw;
                    }
                }
                upsellsEl.textContent = upsellsText;

                viewOrderModal.classList.add('open');
            });
        });

        var editUpload = document.getElementById('edit-image-upload');
        if (editUpload) {
            editUpload.addEventListener('change', function () {
                if (!editUpload.files || !editUpload.files[0]) return;
                var file = editUpload.files[0];
                var blobUrl = URL.createObjectURL(file);
                document.getElementById('edit-preview').src = blobUrl;
                document.getElementById('edit-image-path').textContent = file.name;
            });
        }
    })();
</script>
</body>
</html>

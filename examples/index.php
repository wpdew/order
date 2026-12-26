<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Wpdew\Order\Razom\Storage;

$storage = new Storage(__DIR__ . '/razom-data');
$pdo = $storage->db();
$stmt = $pdo->query(
    'SELECT id, name, old_price, new_price, image, description
     FROM upsale_products
     WHERE is_razom = 1
     ORDER BY sort_order ASC, id ASC'
);
$razomProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order form example</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f7fb; color: #111; margin: 0; }
        .wrap { max-width: 560px; margin: 32px auto; background: #fff; padding: 24px; border-radius: 12px; }
        form { display: grid; gap: 12px; }
        label { display: grid; gap: 6px; font-size: 14px; }
        input, select, button { font: inherit; }
        input, select { padding: 10px; border: 1px solid #ccd2e0; border-radius: 8px; }
        button { padding: 10px 12px; border: 0; border-radius: 8px; background: #2158d9; color: #fff; cursor: pointer; }
        .hint { margin-top: 12px; color: #606b85; font-size: 13px; }
        .frequently-bought { margin-top: 8px; border: 1px solid #d9e0ea; border-radius: 12px; padding: 14px; background: #fff; }
        .frequently-bought h3 { margin: 0 0 12px; font-size: 18px; }
        .upsell-item { display: grid; grid-template-columns: 56px 1fr auto; gap: 10px; align-items: center; border: 1px solid #e4e7ec; border-radius: 10px; padding: 8px; margin-bottom: 8px; }
        .upsell-item img { width: 56px; height: 56px; object-fit: cover; border-radius: 8px; border: 1px solid #d0d7e2; }
        .upsell-name { font-weight: 600; font-size: 14px; margin: 0; }
        .upsell-price { font-size: 13px; color: #475467; margin-top: 2px; }
        .upsell-total { margin-top: 8px; font-size: 14px; font-weight: 700; }
    </style>
</head>
<body>
<main class="wrap">
    <h1>Order form example</h1>
    <form method="post" action="order.php">
        <input type="hidden" name="type" value="offer">
        <input type="hidden" name="product" value="Demo product">
        <input type="hidden" name="product_id" value="5">
        <input type="hidden" name="payment" value="4">
        <input type="hidden" name="delivery" value="1">
        <input type="hidden" name="upsells" id="upsells-field" value="[]">

        <label>
            Name
            <input name="name" required>
        </label>

        <label>
            Phone
            <input name="phone" required placeholder="+380501112233">
        </label>

        <label>
            Price
            <input name="product_price" id="base-price" value="699" required>
        </label>

        <label>
            Count
            <select name="count">
                <option value="1">1</option>
                <option value="2">2</option>
                <option value="3">3</option>
            </select>
        </label>

        <label>
            Comment
            <input name="comment" placeholder="Optional">
        </label>

        <?php if (!empty($razomProducts)): ?>
            <section class="frequently-bought">
                <h3>З цим товаром часто замовляють</h3>
                <?php foreach ($razomProducts as $product): ?>
                    <label class="upsell-item">
                        <img src="<?= htmlspecialchars((string) $product['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="">
                        <span>
                            <span class="upsell-name"><?= htmlspecialchars((string) $product['name'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="upsell-price">
                                <s><?= htmlspecialchars((string) $product['old_price'], ENT_QUOTES, 'UTF-8'); ?> грн</s>
                                <b><?= htmlspecialchars((string) $product['new_price'], ENT_QUOTES, 'UTF-8'); ?> грн</b>
                            </span>
                        </span>
                        <input
                            type="checkbox"
                            class="upsell-checkbox"
                            data-id="<?= (int) $product['id']; ?>"
                            data-name="<?= htmlspecialchars((string) $product['name'], ENT_QUOTES, 'UTF-8'); ?>"
                            data-price="<?= htmlspecialchars((string) $product['new_price'], ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    </label>
                <?php endforeach; ?>
                <div class="upsell-total">Допродажі: <span id="upsell-total-value">0</span> грн</div>
            </section>
        <?php endif; ?>

        <button type="submit">Submit order</button>
    </form>
    <p class="hint">Form submits to <code>examples/order.php</code>, which uses the Razom processor.</p>
</main>
<script>
    (function () {
        var checkboxes = document.querySelectorAll('.upsell-checkbox');
        var upsellsField = document.getElementById('upsells-field');
        var totalNode = document.getElementById('upsell-total-value');
        if (!checkboxes.length || !upsellsField || !totalNode) return;

        function updateUpsells() {
            var upsells = [];
            var total = 0;
            checkboxes.forEach(function (checkbox) {
                if (!checkbox.checked) return;
                var price = parseFloat(checkbox.getAttribute('data-price') || '0');
                total += price;
                upsells.push({
                    id: checkbox.getAttribute('data-id') || '',
                    name: checkbox.getAttribute('data-name') || '',
                    price: price,
                    count: 1
                });
            });
            upsellsField.value = JSON.stringify(upsells);
            totalNode.textContent = String(total);
        }

        checkboxes.forEach(function (checkbox) {
            checkbox.addEventListener('change', updateUpsells);
        });
        updateUpsells();
    })();
</script>
</body>
</html>

<?php

declare(strict_types=1);

//require dirname(__DIR__) . '/vendor/autoload.php';
require './vendor/autoload.php';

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

session_start();

if (!isset($_SESSION['utms']) || !is_array($_SESSION['utms'])) {
    $_SESSION['utms'] = [];
}

$utmParams = ['utm_source', 'utm_medium', 'utm_term', 'utm_content', 'utm_campaign'];
foreach ($utmParams as $utm) {
    if (isset($_GET[$utm]) && !is_array($_GET[$utm])) {
        $_SESSION['utms'][$utm] = trim((string) $_GET[$utm]);
    }
}

$price_old = '1598';
$price_new = '799';
$discount = round((($price_old - $price_new) / $price_old) * 100);
$price_new2 = round($price_new - ($price_new*0.05)); // -5%
$price_new3 = round($price_new - ($price_new*0.1)); // -10%
$price_new4 = round($price_new - ($price_new*0.15)); // -15%
//$price_new3 = round($price_new * 2) / 3; // 1+1=3
//$price_new6 = round($price_new * 4) / 6; // 2+2=6

//$formatted_price_new = number_format($price_new, 0, '.', '&nbsp;');
//$formatted_price_old = number_format($price_old, 0, '.', '&nbsp;');

$product_id = '5';
$fbp = (isset($_GET['fbp'])) ? trim($_GET['fbp']) : '';
$_SESSION['fbp'] = $fbp;

$tiktok = (isset($_GET['tiktok'])) ? trim($_GET['tiktok']) : '';
$_SESSION['tiktok'] = $tiktok;
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Приклад форми</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f5f7fb; color: #111; margin: 0; }
        .wrap { max-width: 560px; margin: 32px auto; background: #fff; padding: 24px; border-radius: 12px; }
        form { display: grid; gap: 12px; }
        label { display: grid; gap: 6px; font-size: 14px; }
        input, select, button { font: inherit; }
        input, select { padding: 10px; border: 1px solid #ccd2e0; border-radius: 8px; }
        button { padding: 10px 12px; border: 0; border-radius: 8px; background: #2158d9; color: #fff; cursor: pointer; }
        .hint { margin-top: 12px; color: #606b85; font-size: 13px; }
        .frequently-bought {
			--fb-bg: #ffffff;
			--fb-surface: #f8fafc;
			--fb-border: #e2e8f0;
			--fb-text: #0f172a;
			--fb-muted: #64748b;
			--fb-accent: #16a34a;
			--fb-accent-soft: #f0fdf4;
			--fb-danger: #94a3b8;
			margin: 20px 0;padding: 16px;background: var(--fb-surface);border: 1px solid var(--fb-border);border-radius: 16px;font-family: inherit;color: var(--fb-text);
		}
		.frequently-bought h3 {margin: 0 0 12px;font-size: 16px;font-weight: 700;line-height: 1.3;text-align: center;}
		.upsell-item {display: grid;grid-template-columns: 56px 1fr auto;align-items: center;gap: 12px;padding: 10px 12px;margin-bottom: 8px;background: var(--fb-bg);border: 1px solid var(--fb-border);border-radius: 12px;cursor: pointer;transition: border-color 0.2s ease, background-color 0.2s ease, box-shadow 0.2s ease;user-select: none;}
		.upsell-item:last-of-type {margin-bottom: 0;}
		.upsell-item:hover {border-color: #cbd5e1;}
		.upsell-item img {width: 56px;height: 56px;object-fit: cover;border-radius: 10px;border: 1px solid var(--fb-border);background: var(--fb-surface);display: block;}
		.upsell-item > span {display: flex;flex-direction: column;gap: 4px;min-width: 0;}
		.upsell-name {font-size: 14px;font-weight: 600;line-height: 1.3;color: var(--fb-text);white-space: nowrap;overflow: hidden;text-overflow: ellipsis;}
		.upsell-price {display: flex;align-items: baseline;gap: 8px;font-size: 13px;}
		.upsell-price s {color: var(--fb-danger);font-size: 12px;}
		.upsell-price b {color: var(--fb-text);font-weight: 700;}
		/* Переключатель (toggle) из самого чекбокса */
		.upsell-checkbox {position: relative;appearance: none;-webkit-appearance: none;width: 46px;height: 26px;margin: 0;border-radius: 999px;background: #cbd5e1;cursor: pointer;flex-shrink: 0;transition: background-color 0.2s ease;}
		.upsell-checkbox::after {content: "";position: absolute;top: 2px;left: 3px;width: 20px;height: 20px;border-radius: 50%;background: #ffffff;box-shadow: 0 1px 3px rgba(15, 23, 42, 0.25);transition: transform 0.2s cubic-bezier(0.4, 0, 0.2, 1);}
		.upsell-checkbox:checked {background: var(--fb-accent);}
		.upsell-checkbox:checked::after {transform: translateX(20px);}
		.upsell-checkbox:focus-visible {outline: 2px solid var(--fb-accent);outline-offset: 2px;}
		/* Подсветка активной карточки через :has() */
		.upsell-item:has(.upsell-checkbox:checked) {background: var(--fb-accent-soft);border-color: var(--fb-accent);box-shadow: 0 0 0 1px rgba(22, 163, 74, 0.15);}
		.upsell-total {margin-top: 12px;padding-top: 12px;border-top: 1px dashed var(--fb-border);display: flex;justify-content: flex-start;align-items: center;font-size: 14px;font-weight: 600;color: var(--fb-muted);}
		#upsell-total-value {color: var(--fb-text);font-size: 16px;font-weight: 700;padding: 0 10px;}
    </style>
<?php if($fbp != ""){ ?>
	<!-- Facebook Pixel Code -->
	<script>
	!function(f,b,e,v,n,t,s)
	{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
	n.callMethod.apply(n,arguments):n.queue.push(arguments)};
	if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
	n.queue=[];t=b.createElement(e);t.async=!0;
	t.src=v;s=b.getElementsByTagName(e)[0];
	s.parentNode.insertBefore(t,s)}(window, document,'script',
	'https://connect.facebook.net/en_US/fbevents.js');
	fbq('init', '<? echo $fbp; ?>');
	fbq('track', 'PageView');
	</script>
	<noscript><img height="1" width="1" style="display:none"
	src="https://www.facebook.com/tr?id=<? echo $fbp; ?>&ev=PageView&noscript=1"
	/></noscript>
	<!-- End Facebook Pixel Code -->
<?php } ?>
<?php if($tiktok != ""){ ?>
	<!-- TikTok Pixel Code Start -->
	<script>
	!function (w, d, t) {
	w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie","holdConsent","revokeConsent","grantConsent"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(
	var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var r="https://analytics.tiktok.com/i18n/pixel/events.js",o=n&&n.partner;ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=r,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};n=document.createElement("script")
	;n.type="text/javascript",n.async=!0,n.src=r+"?sdkid="+e+"&lib="+t;e=document.getElementsByTagName("script")[0];e.parentNode.insertBefore(n,e)};


	ttq.load('<?= $tiktok; ?>');
	ttq.page();
	}(window, document, 'ttq');
	</script>
	<!-- TikTok Pixel Code End -->
<?php } ?>
</head>
<body>
<main class="wrap">
    <h1>Приклад форми</h1>
    <form method="post" action="order.php">
        <input type="hidden" name="type" value="offer">
        <input type="hidden" name="product" value="Demo product">
		<input type="hidden" name="product_price" id="product_price"  value="<?= $price_new; ?>" hidden="hidden" />
        <input type="hidden" name="product_id" value="<?= $product_id ?>">
		<input type="hidden" name="count" value="1">
        <input type="hidden" name="payment" value="4">
        <input type="hidden" name="delivery" value="1">
		<input type="hidden" name="fbp" id="fbp"  value="<?= $fbp; ?>" hidden="hidden" />
        <input type="hidden" name="upsells" id="upsells-field" value="[]">

        <label>
            Ім'я
            <input name="name" placeholder="Ім'я" required>
        </label>

        <label>
            Телефон
            <input name="phone" placeholder="+380 __ ___-__-__" required>
        </label>

        <label>
            Кількість
            <select name="comment" required>
                <option value="" selected disabled>Оберіть кількість</option>
				<option value="1 шт" data-productid="<?= $product_id; ?>" data-count="1" data-prise="<?= $price_new; ?>">1 шт - <?= $price_new; ?>грн</option>
				<option value="2 шт" data-productid="<?= $product_id; ?>" data-count="2" data-prise="<?= $price_new2; ?>">2 шт - <?= round($price_new2 *2); ?>грн (-5% знижки)</option>
				<option value="3 шт" data-productid="<?= $product_id; ?>" data-count="3" data-prise="<?= $price_new3; ?>">3 шт - <?= round($price_new3 *3); ?>грн (-10% знижки)</option>
				<option value="4 шт" data-productid="<?= $product_id; ?>" data-count="4" data-prise="<?= $price_new4; ?>">4 шт - <?= round($price_new4 *4); ?>грн (-15% знижки)</option>
            </select>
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

        <button type="submit">Замовити</button>
    </form>
    
</main>


<script>

	const commentSelect = document.querySelector('select[name="comment"]');

	if (commentSelect) {
	commentSelect.addEventListener('change', function () {
		const selectedOption = this.options[this.selectedIndex];
		if (!selectedOption) return;

		const { count, prise, productid } = selectedOption.dataset;

		const countInput = document.querySelector('input[name="count"]');
		const priceInput = document.querySelector('input[name="product_price"]');
		const productIdInput = document.querySelector('input[name="product_id"]');

		if (countInput) countInput.value = count ?? '';
		if (priceInput) priceInput.value = prise ?? '';
		if (productIdInput) productIdInput.value = productid ?? '';
	});
	}

	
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
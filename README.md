# wpdew/orderclass

PHP library for order delivery to CRMs and channels (Telegram, Email, Google Sheets, LP-CRM, SalesDrive, KeyCRM, Ebash CRM, KeepinCRM, Magnetstore, VoipTime), plus a Razom module with:

- SQLite storage
- admin panel (auth + CSRF)
- integration toggles/settings
- blocked IP management
- internal order collection
- offer/upsale processing

## Installation

```bash
composer require wpdew/orderclass
```

Ready-to-run examples are available in [examples/](/Users/aleks/WORK_PROJECT/GITHUB/ogderclass/examples):

- [index.php](/Users/aleks/WORK_PROJECT/GITHUB/ogderclass/examples/index.php)
- [admin.php](/Users/aleks/WORK_PROJECT/GITHUB/ogderclass/examples/admin.php)
- [order.php](/Users/aleks/WORK_PROJECT/GITHUB/ogderclass/examples/order.php)

### Run examples locally

1. Install dependencies:

```bash
composer install
```

2. Start local PHP server from project root:

```bash
php -S 127.0.0.1:8080 -t examples
```

3. Open in browser:

- Order form: `http://127.0.0.1:8080/index.php`
- Admin panel: `http://127.0.0.1:8080/admin.php`

4. Login to admin panel with default credentials:

- login: `admin`
- password: `admin12345`

Example data (SQLite) will be created automatically in:

- `examples/razom-data/.secure/razom_database.db`

In the admin panel, first add products in **Товари** tab and mark **Показувати в блоці «Разом»** — then [index.php](/Users/aleks/WORK_PROJECT/GITHUB/ogderclass/examples/index.php) will show upsell block and submit selected upsells in `upsells` payload.

## Add to an existing project

If you already have a project and want to embed Razom flow into current pages/endpoints:

1. Install package:

```bash
composer require wpdew/orderclass
```

2. Initialize Razom once (for example in your bootstrap/container):

```php
use Wpdew\Order\Razom\Razom;

session_start();
$razom = new Razom(__DIR__ . '/storage/razom-data');
```

3. Add admin route/page and render panel:

```php
echo $razom->renderAdmin($_SERVER, $_GET, $_POST, $_SESSION);
```

4. In your existing order handler, pass posted data to Razom:

```php
$result = $razom->processOrder($_POST, $_SERVER, $_SESSION);
```

- use `type=offer` for regular order
- use `type=upsale` for post-order upsale click

5. Keep your current frontend form, but ensure required payload fields are sent:

- `name`, `phone`, `product`, `product_id`, `product_price`, `count`
- optional: `comment`, `payment`, `delivery`, `delivery_adress`, `upsells`

6. Configure integrations in admin page (**Інтеграції** tab), then enable needed ones.

7. (Optional) Use your own thank-you page UI, but keep backend call through `processOrder(...)`.

## 1) Base `Order` class usage

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Wpdew\Order\Order;

session_start();

$order = new Order();

$payload = [
    'name' => 'Aleks',
    'phone' => '0679999999',
    'product_id' => '5',
    'product_title' => 'Test product',
    'product_price' => 650,
    'count' => 1,
    'comment' => 'Call me after 18:00',
    'payment' => '4',
    'delivery' => '1',
    'delivery_adress' => 'Kyiv',
];

$telegramMessage = [
    'Імʼя:' => $payload['name'],
    'Телефон:' => $payload['phone'],
    'Товар:' => $payload['product_title'],
];

$response = $order->sendToTelegram('BOT_TOKEN', 'CHAT_ID', $telegramMessage);
var_dump($response);
```

## 2) Razom module quick start

`Razom` is a higher-level wrapper around `Order`:

- reads enabled integrations from DB
- routes requests to selected integrations
- stores orders internally when `internal_orders` is enabled
- supports `offer` and `upsale`

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Wpdew\Order\Razom\Razom;

session_start();

$razom = new Razom(__DIR__ . '/razom-data');
```

On first run DB and default records are created automatically:

- admin: `admin`
- password: `admin12345`

## 3) Admin panel endpoint

Create `admin.php`:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Wpdew\Order\Razom\Razom;

session_start();

$razom = new Razom(__DIR__ . '/razom-data');
echo $razom->renderAdmin($_SERVER, $_GET, $_POST, $_SESSION);
```

In the admin panel you can:

- enable/disable integrations
- edit integration settings JSON
- update admin credentials
- manage blocked IPs
- view/delete last 100 orders

## 4) Order endpoint (`offer` + `upsale`)

Create `order.php`:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Wpdew\Order\Razom\Razom;

session_start();

if (!isset($_SESSION['utms'])) {
    $_SESSION['utms'] = [];
}

$utmParams = ['utm_source', 'utm_medium', 'utm_term', 'utm_content', 'utm_campaign'];
foreach ($utmParams as $utm) {
    if (isset($_GET[$utm])) {
        $_SESSION['utms'][$utm] = (string) $_GET[$utm];
    }
}

$razom = new Razom(__DIR__ . '/razom-data');
$result = $razom->processOrder($_POST, $_SERVER, $_SESSION);

header('Content-Type: application/json; charset=UTF-8');
echo json_encode($result, JSON_UNESCAPED_UNICODE);
```

Supported `type` values:

- `offer` (default)
- `upsale`

## 5) Integration settings format (admin JSON)

Use the following keys in integration settings:

- `google_sheets`: `{"url":"https://script.google.com/..."}`
- `telegram`: `{"token":"...","chat_id":"...","spam_chat_id":"..."}`
- `email`: `{"email":"orders@example.com"}`
- `lp_crm`: `{"token":"...","address":"https://...","office":"1"}`
- `salesdrive`: `{"token":"...","sources":"https://.../handler/"}`
- `keycrm`: `{"token":"...","sources":"...","voronka":"..."}` (`voronka` optional)
- `ebash_crm`: `{"token":"...","address":"https://...","office":"1"}`
- `keepin_crm`: `{"token":"..."}`
- `magnetstore`: `{"token":"...","tenant":"..."}`
- `voiptime`: `{"api_key":"...","crm_url":"https://...","shop_id":"1","project_id":"1"}`
- `bayer_stat`: `{"url":"https://..."}`
- `internal_orders`: `{}`

## 6) Database

Razom SQLite tables:

- `users`
- `integrations`
- `blocked_ips`
- `orders`
- `upsale_products`
- `upsale_block_settings`
- `product_pricing`

Database file:

`<baseDir>/.secure/razom_database.db`

## 7) Security notes

- Change default admin credentials immediately.
- Keep `baseDir` outside public web root if possible.
- Use HTTPS for all forms and callbacks.
- Validate incoming fields in your project-level code before calling `processOrder`.

## 8) Backward compatibility aliases

These aliases are available:

- `Order` => `Wpdew\Order\Order`
- `Razom` => `Wpdew\Order\Razom\Razom`

You can still use namespaced classes directly.

## 9) If move class to root 

Change index.php, order.php and admin.php to use root autoload 

```php
require dirname(__DIR__) . '/vendor/autoload.php';
```

to 

```php
require './vendor/autoload.php';
```
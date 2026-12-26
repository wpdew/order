<?php

declare(strict_types=1);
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
            <input name="product_price" value="699" required>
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

        <button type="submit">Submit order</button>
    </form>
    <p class="hint">Form submits to <code>examples/order.php</code>, which uses the Razom processor.</p>
</main>
</body>
</html>

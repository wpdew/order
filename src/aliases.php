<?php

$classMap = [
    'Wpdew\Order\Order' => 'Order',
    'Wpdew\Order\Razom\Razom' => 'Razom',
];

foreach ($classMap as $class => $alias) {
    class_alias($class, $alias);
}

/**
 * This class needs to be defined explicitly as scripts must be recognized by
 * the autoloader.
 */


if (\false) {
    class Order extends \Wpdew\Order\Order
    {
    }

    class Razom extends \Wpdew\Order\Razom\Razom
    {
    }
}
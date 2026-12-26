<?php

declare(strict_types=1);

namespace Wpdew\Order\Razom;

use Wpdew\Order\Order;

class Razom
{
    /** @var Storage */
    private $storage;

    /** @var Processor */
    private $processor;

    /** @var AdminPanel */
    private $adminPanel;

    public function __construct(string $baseDir, ?Order $order = null)
    {
        $this->storage = new Storage($baseDir);
        $this->processor = new Processor($this->storage, $order);
        $this->adminPanel = new AdminPanel($this->storage);
    }

    public function storage(): Storage
    {
        return $this->storage;
    }

    public function processOrder(array $request, array $server, array &$session): array
    {
        $type = isset($request['type']) ? (string) $request['type'] : 'offer';
        if ($type === 'upsale') {
            return $this->processor->processUpsale($request, $server, $session);
        }

        return $this->processor->processOffer($request, $server, $session);
    }

    public function renderAdmin(array $server, array $get, array $post, array &$session): string
    {
        return $this->adminPanel->handle($server, $get, $post, $session);
    }
}

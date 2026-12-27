<?php

declare(strict_types=1);

namespace Wpdew\Order\Razom;

use Throwable;
use Wpdew\Order\Order;

class Processor
{
    /** @var Storage */
    private $storage;

    /** @var Order */
    private $order;

    public function __construct(Storage $storage, ?Order $order = null)
    {
        $this->storage = $storage;
        $this->order = $order ?: new Order();
    }

    public function processOffer(array $request, array $server, array &$session): array
    {
        $payload = $this->buildPayload($request, $server, $session);
        $integrations = $this->storage->getEnabledIntegrationsMap();
        $isSpam = $this->isSpam($payload, $request, $server);

        $integrationResults = [];
        if ($isSpam) {
            $integrationResults = $this->handleSpam($integrations, $payload);
        } else {
            $integrationResults = $this->dispatchEnabledIntegrations($integrations, $payload);
        }

        if (isset($integrations['internal_orders'])) {
            $this->storage->createOrder($this->buildOrderRow($payload, $isSpam ? 1 : 0));
        }

        return [
            'status' => 'success',
            'is_spam' => $isSpam,
            'order' => $payload,
            'results' => $integrationResults,
        ];
    }

    public function processUpsale(array $request, array $server, array &$session): array
    {
        $payload = $this->buildPayload($request, $server, $session);
        $payload['name'] = $payload['name'] . ' (допродаж)';

        $integrations = $this->storage->getEnabledIntegrationsMap();
        $integrationResults = $this->dispatchEnabledIntegrations($integrations, $payload);

        if (isset($integrations['internal_orders'])) {
            $this->storage->createOrder($this->buildOrderRow($payload, 0));
        }

        return [
            'status' => 'success',
            'is_spam' => false,
            'order' => $payload,
            'results' => $integrationResults,
        ];
    }

    private function buildPayload(array $request, array $server, array $session): array
    {
        $name = isset($request['name']) ? trim((string) $request['name']) : '';
        $phone = isset($request['phone']) ? preg_replace('/[^0-9]/', '', (string) $request['phone']) : '';
        $comment = isset($request['comment']) ? trim((string) $request['comment']) : '';
        $color = isset($request['color']) ? trim((string) $request['color']) : '';
        $size = isset($request['size']) ? trim((string) $request['size']) : '';

        if ($color !== '') {
            $comment .= ($comment !== '' ? ' | ' : '') . 'Колір: ' . $color;
        }
        if ($size !== '') {
            $comment .= ($comment !== '' ? ' | ' : '') . 'Розмір: ' . $size;
        }

        $productPrice = isset($request['product_price']) ? (float) $request['product_price'] : 0.0;
        $count = isset($request['count']) ? (int) $request['count'] : 1;
        $count = $count > 0 ? $count : 1;
        $upsellsJson = isset($request['upsells']) ? (string) $request['upsells'] : '';
        $upsells = $this->parseUpsells($upsellsJson);
        $baseTotal = $productPrice * $count;
        $upsellTotal = 0.0;
        foreach ($upsells as $upsell) {
            $upsellTotal += ((float) $upsell['price']) * ((int) $upsell['count']);
        }
        $totalSum = $baseTotal + $upsellTotal;

        $ip = $this->resolveIpAddress($server);
        $website = isset($server['HTTP_HOST']) ? (string) $server['HTTP_HOST'] : '';
        if ($website === '' && isset($server['SERVER_NAME'])) {
            $website = (string) $server['SERVER_NAME'];
        }

        $utms = isset($session['utms']) && is_array($session['utms']) ? $session['utms'] : [];

        return [
            'name' => $name,
            'phone' => $phone,
            'product_id' => isset($request['product_id']) ? (string) $request['product_id'] : '',
            'product_title' => isset($request['product']) ? (string) $request['product'] : '',
            'product_price' => $productPrice,
            'count' => $count,
            'comment' => $comment,
            'payment' => isset($request['payment']) ? (string) $request['payment'] : '4',
            'delivery' => isset($request['delivery']) ? (string) $request['delivery'] : '1',
            'delivery_adress' => isset($request['delivery_adress']) ? (string) $request['delivery_adress'] : '',
            'additional_1' => isset($request['additional_1']) ? (string) $request['additional_1'] : '',
            'additional_2' => isset($request['additional_2']) ? (string) $request['additional_2'] : '',
            'additional_3' => isset($request['additional_3']) ? (string) $request['additional_3'] : '',
            'additional_4' => isset($request['additional_4']) ? (string) $request['additional_4'] : '',
            'email' => isset($request['email']) ? (string) $request['email'] : '',
            'website' => $website,
            'user_key' => isset($request['user_key']) ? (string) $request['user_key'] : '',
            'upsells' => $upsells,
            'upsells_json' => $upsellsJson,
            'total_sum' => $totalSum,
            'utm_source' => isset($utms['utm_source']) ? (string) $utms['utm_source'] : '',
            'utm_medium' => isset($utms['utm_medium']) ? (string) $utms['utm_medium'] : '',
            'utm_term' => isset($utms['utm_term']) ? (string) $utms['utm_term'] : '',
            'utm_content' => isset($utms['utm_content']) ? (string) $utms['utm_content'] : '',
            'utm_campaign' => isset($utms['utm_campaign']) ? (string) $utms['utm_campaign'] : '',
            'ip_address' => $ip,
            'user_agent' => isset($server['HTTP_USER_AGENT']) ? (string) $server['HTTP_USER_AGENT'] : '',
        ];
    }

    private function isSpam(array $payload, array $request, array $server): bool
    {
        if ($this->storage->isBlockedIp((string) $payload['ip_address'])) {
            return true;
        }

        $umob = isset($request['umob']) ? (string) $request['umob'] : '0';
        if ($umob !== '1') {
            return false;
        }

        $agent = isset($server['HTTP_USER_AGENT']) ? (string) $server['HTTP_USER_AGENT'] : '';
        $isMobile = (bool) preg_match(
            '/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini|Mobile|Tablet|Phone|nokia|samsung|htc|sony|huawei|xiaomi|miui|lg|motorola/i',
            $agent
        );

        return !$isMobile;
    }

    private function dispatchEnabledIntegrations(array $integrations, array $payload): array
    {
        $results = [];
        $telegramPayload = $this->buildTelegramPayload($payload);

        if (isset($integrations['bayer_stat']['url']) && trim((string) $integrations['bayer_stat']['url']) !== '') {
            $results['bayer_stat'] = $this->safeCall(function () use ($integrations, $payload) {
                $bayerPayload = $payload;
                $configuredKey = trim((string) ($integrations['bayer_stat']['user_key'] ?? ''));
                if ($configuredKey !== '') {
                    $bayerPayload['user_key'] = $configuredKey;
                }
                return $this->order->sendToBayerStat((string) $integrations['bayer_stat']['url'], $bayerPayload);
            });
        }

        if (isset($integrations['google_sheets']['url']) && trim((string) $integrations['google_sheets']['url']) !== '') {
            $results['google_sheets'] = $this->safeCall(function () use ($integrations, $payload) {
                return $this->order->sendToGoogleSheets((string) $integrations['google_sheets']['url'], $payload);
            });
        }

        if (isset($integrations['telegram'])) {
            $token = trim((string) ($integrations['telegram']['token'] ?? ''));
            $chatId = trim((string) ($integrations['telegram']['chat_id'] ?? ''));
            if ($token !== '' && $chatId !== '') {
                $results['telegram'] = $this->safeCall(function () use ($token, $chatId, $telegramPayload) {
                    return $this->order->sendToTelegram($token, $chatId, $telegramPayload);
                });
            }
        }

        if (isset($integrations['email']['email']) && trim((string) $integrations['email']['email']) !== '') {
            $results['email'] = $this->safeCall(function () use ($integrations, $telegramPayload) {
                return $this->order->sendEmail((string) $integrations['email']['email'], $telegramPayload);
            });
        }

        if (isset($integrations['lp_crm'])) {
            $token = trim((string) ($integrations['lp_crm']['token'] ?? ''));
            $address = trim((string) ($integrations['lp_crm']['address'] ?? ''));
            $office = trim((string) ($integrations['lp_crm']['office'] ?? '1'));
            if ($token !== '' && $address !== '') {
                $results['lp_crm'] = $this->safeCall(function () use ($token, $address, $office, $payload) {
                    $this->order->sendToLpCrm($token, $address, $payload, $office);
                    return ['status' => 'success', 'message' => 'Order sent to LP-CRM'];
                });
            }
        }

        if (isset($integrations['salesdrive'])) {
            $token = trim((string) ($integrations['salesdrive']['token'] ?? ''));
            $sources = trim((string) ($integrations['salesdrive']['sources'] ?? ''));
            if ($token !== '' && $sources !== '') {
                $results['salesdrive'] = $this->safeCall(function () use ($token, $sources, $payload) {
                    $this->order->sendToSalesDrive($token, $sources, $payload);
                    return ['status' => 'success', 'message' => 'Order sent to SalesDrive'];
                });
            }
        }

        if (isset($integrations['keycrm'])) {
            $token = trim((string) ($integrations['keycrm']['token'] ?? ''));
            $sourceId = trim((string) ($integrations['keycrm']['sources'] ?? ''));
            $pipelineId = trim((string) ($integrations['keycrm']['voronka'] ?? ''));
            if ($token !== '' && $sourceId !== '') {
                $results['keycrm'] = $this->safeCall(function () use ($token, $sourceId, $pipelineId, $payload) {
                    if ($pipelineId !== '') {
                        $this->order->sendToKeyCrmLead($token, $sourceId, $pipelineId, $payload);
                    } else {
                        $this->order->sendToKeyCrm($token, $sourceId, $payload);
                    }
                    return ['status' => 'success', 'message' => 'Order sent to KeyCRM'];
                });
            }
        }

        if (isset($integrations['ebash_crm'])) {
            $token = trim((string) ($integrations['ebash_crm']['token'] ?? ''));
            $address = trim((string) ($integrations['ebash_crm']['address'] ?? ''));
            $office = trim((string) ($integrations['ebash_crm']['office'] ?? '1'));
            if ($token !== '' && $address !== '') {
                $results['ebash_crm'] = $this->safeCall(function () use ($token, $address, $office, $payload) {
                    $this->order->sendToEbashCrm($token, $address, $office, $payload);
                    return ['status' => 'success', 'message' => 'Order sent to Ebash CRM'];
                });
            }
        }

        if (isset($integrations['keepin_crm']['token']) && trim((string) $integrations['keepin_crm']['token']) !== '') {
            $results['keepin_crm'] = $this->safeCall(function () use ($integrations, $payload) {
                $this->order->sendToKeepinCRM((string) $integrations['keepin_crm']['token'], $payload);
                return ['status' => 'success', 'message' => 'Order sent to KeepinCRM'];
            });
        }

        if (isset($integrations['magnetstore'])) {
            $token = trim((string) ($integrations['magnetstore']['token'] ?? ''));
            $tenant = trim((string) ($integrations['magnetstore']['tenant'] ?? ''));
            if ($token !== '' && $tenant !== '') {
                $results['magnetstore'] = $this->safeCall(function () use ($token, $tenant, $payload) {
                    return $this->order->sendToMagnetstore($token, $tenant, $payload);
                });
            }
        }

        if (isset($integrations['voiptime'])) {
            $apiKey = trim((string) ($integrations['voiptime']['api_key'] ?? ''));
            $crmUrl = trim((string) ($integrations['voiptime']['crm_url'] ?? ''));
            $shopId = trim((string) ($integrations['voiptime']['shop_id'] ?? '1'));
            $projectId = trim((string) ($integrations['voiptime']['project_id'] ?? '1'));
            if ($apiKey !== '' && $crmUrl !== '') {
                $results['voiptime'] = $this->safeCall(function () use ($apiKey, $crmUrl, $payload, $shopId, $projectId) {
                    return $this->order->sendToVoipTimeOrder($apiKey, $crmUrl, $payload, $shopId, $projectId);
                });
            }
        }

        return $results;
    }

    private function handleSpam(array $integrations, array $payload): array
    {
        $results = [];
        if (!isset($integrations['telegram'])) {
            return $results;
        }

        $token = trim((string) ($integrations['telegram']['token'] ?? ''));
        $spamChat = trim((string) ($integrations['telegram']['spam_chat_id'] ?? ''));
        if ($token === '' || $spamChat === '') {
            return $results;
        }

        $results['telegram_spam'] = $this->safeCall(function () use ($token, $spamChat, $payload) {
            return $this->order->sendToTelegram($token, $spamChat, $this->buildTelegramPayload($payload));
        });

        return $results;
    }

    private function buildTelegramPayload(array $payload): array
    {
        $message = [
            '💁‍♂️ Ім`я:' => $payload['name'],
            '📱 Телефон:' => $payload['phone'],
            '📍 ID продукта:' => $payload['product_id'],
            '📦 Товар:' => $payload['product_title'] . ' ' . $payload['count'] . ' шт',
            '💸 Ціна:' => $payload['product_price'] . ' грн',
            '📍 Кількість:' => $payload['count'] . ' шт',
            '💸 Базова сума:' => ((float) $payload['product_price'] * (int) $payload['count']) . ' грн',
        ];

        if (!empty($payload['upsells']) && is_array($payload['upsells'])) {
            $upsellLines = [];
            foreach ($payload['upsells'] as $upsell) {
                $upsellLines[] = '✓ ' . $upsell['name'] . ' - ' . $upsell['price'] . ' грн x' . $upsell['count'];
            }
            if ($upsellLines) {
                $message['🎁 Допродажі:'] = implode("\n", $upsellLines);
            }
        }

        $message['💸 ЗАГАЛЬНА СУМА:'] = $payload['total_sum'] . ' грн';
        $message['🌐 Сайт:'] = $payload['website'];
        $message['📌 IP-замовлення:'] = $payload['ip_address'];
        $message['📅 Дата:'] = date('Y-m-d H:i:s');

        if ($payload['utm_source'] !== '') {
            $message['🔖 UTM Source:'] = $payload['utm_source'];
        }
        if ($payload['utm_medium'] !== '') {
            $message['🔖 UTM Medium:'] = $payload['utm_medium'];
        }
        if ($payload['utm_campaign'] !== '') {
            $message['🔖 UTM Campaign:'] = $payload['utm_campaign'];
        }
        if ($payload['utm_term'] !== '') {
            $message['🔖 UTM Term:'] = $payload['utm_term'];
        }
        if ($payload['utm_content'] !== '') {
            $message['🔖 UTM Content:'] = $payload['utm_content'];
        }

        return $message;
    }

    private function buildOrderRow(array $payload, int $isSpam): array
    {
        return [
            'name' => $payload['name'],
            'phone' => $payload['phone'],
            'product_id' => $payload['product_id'],
            'product_title' => $payload['product_title'],
            'product_price' => $payload['product_price'],
            'count' => $payload['count'],
            'total_sum' => $payload['total_sum'],
            'comment' => $payload['comment'],
            'payment' => $payload['payment'],
            'delivery' => $payload['delivery'],
            'delivery_adress' => $payload['delivery_adress'],
            'additional_1' => $payload['additional_1'],
            'additional_2' => $payload['additional_2'],
            'additional_3' => $payload['additional_3'],
            'additional_4' => $payload['additional_4'],
            'upsells' => $payload['upsells_json'],
            'utm_source' => $payload['utm_source'],
            'utm_medium' => $payload['utm_medium'],
            'utm_term' => $payload['utm_term'],
            'utm_content' => $payload['utm_content'],
            'utm_campaign' => $payload['utm_campaign'],
            'ip_address' => $payload['ip_address'],
            'user_agent' => $payload['user_agent'],
            'is_spam' => $isSpam,
        ];
    }

    private function safeCall(callable $callable): array
    {
        try {
            $result = $callable();
            if (is_array($result) && isset($result['status'])) {
                return $result;
            }

            return [
                'status' => 'success',
                'message' => 'Completed',
            ];
        } catch (Throwable $e) {
            return [
                'status' => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }

    private function resolveIpAddress(array $server): string
    {
        if (!empty($server['HTTP_CLIENT_IP'])) {
            return (string) $server['HTTP_CLIENT_IP'];
        }

        if (!empty($server['HTTP_X_FORWARDED_FOR'])) {
            $raw = explode(',', (string) $server['HTTP_X_FORWARDED_FOR']);
            return trim((string) $raw[0]);
        }

        return isset($server['REMOTE_ADDR']) ? (string) $server['REMOTE_ADDR'] : '';
    }

    private function parseUpsells(string $upsellsJson): array
    {
        if ($upsellsJson === '') {
            return [];
        }

        $decoded = json_decode(stripslashes($upsellsJson), true);
        if (!is_array($decoded)) {
            return [];
        }

        $result = [];
        foreach ($decoded as $item) {
            if (!is_array($item) || !isset($item['name']) || !isset($item['price'])) {
                continue;
            }
            $result[] = [
                'id' => isset($item['id']) ? (string) $item['id'] : '',
                'name' => (string) $item['name'],
                'price' => (float) $item['price'],
                'count' => isset($item['count']) ? max(1, (int) $item['count']) : 1,
            ];
        }

        return $result;
    }
}

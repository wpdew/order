<?php

declare(strict_types=1);

namespace Wpdew\Order;

use Exception;

class Order
{
    public function greet(string $name): string
    {
        return 'Hi ' . $name . ' from Order Class';
    }

	//send sendToGoogleSheets function
	public function sendToGoogleSheets($googleURL, $arrData) {
		$params = '';
		$arrData = array_merge(
			array('Timestamp' => date("d.m.Y H:i")),
			$arrData
		);

		foreach ($arrData as $key => $value) {
			$params .= urlencode($key) . '=' . urlencode($value) . '&';
		}
		$sendToSheets = fopen("{$googleURL}?{$params}", "r");
		if ($sendToSheets === false) {
			return [
				'status' => 'error',
				'message' => 'Failed to send data to Google Sheets'
			];
		}else{
			return [
				'status' => 'success',
				'message' => 'Data sent to Google Sheets successfully'
			];
		}
	}

    public function sendToTelegram(string $tgtoken, string $tgchatid, array $arrTg): array
	{
		$txt = '';
		foreach ($arrTg as $key => $value) {
			$txt .= (string) $key . ' ' . (string) $value . "\n";
		}
		$txt = trim($txt);
		if (function_exists('mb_substr')) {
			$txt = mb_substr($txt, 0, 4096, 'UTF-8');
		} elseif (strlen($txt) > 4096) {
			$txt = substr($txt, 0, 4096);
		}

		$url = "https://api.telegram.org/bot{$tgtoken}/sendMessage";

		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => http_build_query([
				'chat_id' => $tgchatid,
				'text' => $txt
			]),
			CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 15,
		]);

		$response = curl_exec($ch);
		$error = curl_error($ch);
		$http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		if ($response === false || $error !== '' || $http_code < 200 || $http_code >= 300) {
			return ['status' => 'error', 'message' => 'Telegram sendMessage failed: HTTP ' . $http_code . ' ' . $error];
		}

		$result = json_decode($response, true);
		if (empty($result['ok'])) {
			return ['status' => 'error', 'message' => $result['description'] ?? 'Unknown error'];
		}

		return ['status' => 'success', 'message' => 'Message sent successfully'];
	}

   public function sendEmail(string $email, array $arrTg): array
	{
		$subject = "Заказ товара ";
		$message = "<b>Заказ товара</b><br/><hr/><br/>";
		foreach ($arrTg as $key => $value) {
			$message .= "<b>{$key}</b> {$value}<br/>";
		}
		$message .= "<hr/><br/><b>Дата: </b> " . date("Y-m-d H:i:s") . "<br/>";
		$message .= "Разработка конфигуратора  <a href='https://t.me/WpDews'>@WpDews</a><br/>";

		$headers = "Content-type: text/html; charset=UTF-8\r\n";
		$success = mail($email, $subject, $message, $headers);

		if (!$success) {
			return [
				'status' => 'error',
				'message' => 'Failed to send email'
			];
		}

		return [
			'status' => 'success',
			'message' => 'Email sent successfully'
		];
	}

    public function getCaptcha(string $secretKey, string $responseToken): object
    {
        $url = "https://www.google.com/recaptcha/api/siteverify?secret={$secretKey}&response={$responseToken}";
        $result = file_get_contents($url);
        if ($result === false) {
            throw new Exception('Captcha verification failed');
        }

        $decoded = json_decode($result);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON from Captcha response');
        }

        return $decoded;
    }

    public function sendToLpCrm(string $token, string $url, array $dataarray, string $office = '1'): void
    {
        $products_list = [[
			'product_id' => $dataarray['product_id'],
			'price' => $dataarray['product_price'],
			'count' => $dataarray['count'],
		]];

        if (!empty($dataarray['upsells']) && is_array($dataarray['upsells'])) {
            foreach ($dataarray['upsells'] as $upsell) {
                if (!is_array($upsell)) {
                    continue;
                }
                $products_list[] = [
                    'product_id' => $upsell['id'] ?? '',
                    'price' => $upsell['price'] ?? 0,
                    'count' => $upsell['count'] ?? 1,
                ];
            }
        }

        $data = [
            'phone' => $dataarray['phone'],
            'bayer_name' => $dataarray['name'],
            'email' => $dataarray['email'] ?? '',
            'comment' => ($dataarray['product_title'] ?? '') . ' ' . ($dataarray['comment'] ?? ''),
            'site' => $dataarray['website'] ?? ($_SERVER['SERVER_NAME'] ?? ''),
            'ip' => $dataarray['ip_address'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''),
            'country' => 'UA',
            'office' => (int) $office,
            'delivery' => $dataarray['delivery'] ?? '',
            'payment' => $dataarray['payment'] ?? '',
            'delivery_adress' => $dataarray['delivery_adress'] ?? '',
            'additional_1' => $dataarray['additional_1'] ?? '',
            'additional_2' => $dataarray['additional_2'] ?? '',
            'additional_3' => $dataarray['additional_3'] ?? '',
            'additional_4' => $dataarray['additional_4'] ?? '',
            'products' => $products_list,
            'utm_source' => $dataarray['utm_source'] ?? ($_SESSION['utms']['utm_source'] ?? ''),
            'utm_medium' => $dataarray['utm_medium'] ?? ($_SESSION['utms']['utm_medium'] ?? ''),
            'utm_term' => $dataarray['utm_term'] ?? ($_SESSION['utms']['utm_term'] ?? ''),
            'utm_content' => $dataarray['utm_content'] ?? ($_SESSION['utms']['utm_content'] ?? ''),
            'utm_campaign' => $dataarray['utm_campaign'] ?? ($_SESSION['utms']['utm_campaign'] ?? ''),
        ];

        $ch = curl_init(rtrim($url, '/') . '/api/v2/addNewOrder');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
            CURLOPT_POSTFIELDS => json_encode($data, JSON_UNESCAPED_UNICODE),
        ]);
        $response = curl_exec($ch);
        if ($response === false) {
            throw new Exception('LPCRM request failed: ' . curl_error($ch));
        }
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode !== 201 && $httpCode !== 409) {
            throw new Exception('LPCRM request failed: HTTP ' . $httpCode);
        }
    }

    public function sendToMagnetstore(string $token, string $tenant, array $data): array
	{
		$ip_address = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

		$payload = [
			"office" => 1,
			"country_id" => 250,
			"products" => [[
				"id" => (int) $data['product_id'],
				"amount" => (int) $data['count'],
				"price" => (float) $data['product_price']
			]],
			"fio" => $data['name'] ?? '',
			"phone" => $data['phone'] ?? '',
			"comment" => $data['comment'] ?? '',
			"payment" => 1,
			"additional_field_1" => $data['additional_1'] ?? '',
			"additional_field_2" => $data['additional_2'] ?? '',
			"additional_field_3" => $data['additional_3'] ?? '',
			"additional_field_4" => $data['additional_4'] ?? '',
			"utm_source" => $_SESSION['utms']['utm_source'] ?? '',
			"utm_medium" => $_SESSION['utms']['utm_medium'] ?? '',
			"utm_campaign" => $_SESSION['utms']['utm_campaign'] ?? '',
			"utm_term" => $_SESSION['utms']['utm_term'] ?? '',
			"utm_content" => $_SESSION['utms']['utm_content'] ?? '',
			"order_website" => (empty($_SERVER['HTTPS']) ? 'http' : 'https') . "://{$_SERVER['HTTP_HOST']}",
			"user_ip" => $ip_address,
		];

		$url = "https://{$tenant}.go.profi-crm.com/open-api/order-store?token={$token}";

		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
			CURLOPT_HTTPHEADER => [
				'Content-Type: application/json',
				'Accept: application/json',
			]
		]);

		$response = curl_exec($ch);
		$error = curl_error($ch);
		curl_close($ch);

		if ($response === false || !empty($error)) {
			return [
				'status' => 'error',
				'message' => 'Magnetstore request failed: ' . $error
			];
		}

		$result = json_decode($response);
		if (!is_object($result) && !is_array($result)) {
			return [
				'status' => 'error',
				'message' => htmlspecialchars($response) ?? 'Unknown error from Magnetstore API'
			];
		}

		return [
			'status' => 'success',
			'message' => 'Order sent successfully to Magnetstore'
		];
	}

	/**
     * Отправка заказа в SalesDrive
     *
     * @param string $token
     * @param string $url
     * @param array $data
     * @throws Exception
     */
    public function sendToSalesDrive(string $token, string $url, array $data): void
    {
        $products = [[
            "id" => $data['product_id'],
            "name" => $data['product_title'],
            "costPerItem" => $data['product_price'],
            "amount" => $data['count'],
            "description" => "",
            "discount" => "",
            "sku" => ""
        ]];

        if (!empty($data['upsells']) && is_array($data['upsells'])) {
            foreach ($data['upsells'] as $upsell) {
                if (!is_array($upsell)) {
                    continue;
                }
                $products[] = [
                    'id' => $upsell['id'] ?? '',
                    'name' => $upsell['name'] ?? '',
                    'costPerItem' => $upsell['price'] ?? 0,
                    'amount' => $upsell['count'] ?? 1,
                    'description' => '',
                    'discount' => '',
                    'sku' => '',
                ];
            }
        }

        $payload = [
            "form" => $token,
            "getResultData" => "1",
            "products" => $products,
            "comment" => $data['comment'],
            "fName" => $data['name'],
            "lName" => "",
            "mName" => "",
            "phone" => $data['phone'],
            "email" => $data['email'] ?? "",
            "con_comment" => $data['comment'],
            "shipping_method" => "",
            "payment_method" => "",
            "shipping_address" => "",
            "novaposhta" => [
                "ServiceType" => "",
                "payer" => "",
                "area" => "",
                "region" => "",
                "city" => "",
                "cityNameFormat" => "",
                "WarehouseNumber" => "",
                "Street" => "",
                "BuildingNumber" => "",
                "Flat" => "",
            ],
            "ukrposhta" => [
                "ServiceType" => "",
                "payer" => "",
                "type" => "",
                "city" => "",
                "WarehouseNumber" => "",
                "Street" => "",
                "BuildingNumber" => "",
                "Flat" => "",
            ],
            "sajt" => "",
            "organizationId" => "",
            "shipping_costs" => "",
            "stockId" => "",
            "utmSourceFull" => $data['utm_source'] ?? ($_SESSION['utms']['utm_source'] ?? ''),
            "utmSource" => $data['utm_source'] ?? ($_SESSION['utms']['utm_source'] ?? ''),
            "utmMedium" => $data['utm_medium'] ?? ($_SESSION['utms']['utm_medium'] ?? ''),
            "utmCampaign" => $data['utm_campaign'] ?? ($_SESSION['utms']['utm_campaign'] ?? ''),
            "utmContent" => $data['utm_content'] ?? ($_SESSION['utms']['utm_content'] ?? ''),
            "utmTerm" => $data['utm_term'] ?? ($_SESSION['utms']['utm_term'] ?? ''),
            "utmPage" => $_SERVER['HTTP_REFERER'] ?? '',
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ]);
        $res = curl_exec($ch);
        if ($res === false) {
            throw new Exception('SalesDrive request failed: ' . curl_error($ch));
        }
        curl_close($ch);
    }

    /**
     * Отправка заказа в KeyCRM
     *
     * @param string $token
     * @param string $sourceId
     * @param array $data
     * @throws Exception
     */
    public function sendToKeyCrm(string $token, string $sourceId, array $data): void
    {
        $payload = [
            "source_id" => $sourceId,
            "buyer" => [
                "full_name" => $data['name'],
                "email" => $data['email'],
                "phone" => $data['phone']
            ],
            "shipping" => [
                "shipping_address_city" => $_POST['address_city'] ?? '',
                "shipping_receive_point" => $_POST['address_street'] ?? '',
                "shipping_address_country" => $_POST['address_country'] ?? '',
                "shipping_address_region" => $_POST['address_region'] ?? '',
                "shipping_address_zip" => $_POST['address_zip'] ?? ''
            ],
            "marketing" => [
                "utm_source" => $_SESSION['utms']['utm_source'] ?? '',
                "utm_medium" => $_SESSION['utms']['utm_medium'] ?? '',
                "utm_campaign" => $_SESSION['utms']['utm_campaign'] ?? '',
                "utm_term" => $_SESSION['utms']['utm_term'] ?? '',
                "utm_content" => $_SESSION['utms']['utm_content'] ?? ''
            ],
            "products" => [[
                "price" => $data['product_price'],
                "quantity" => $data['count'],
                "name" => $data['product_title'],
                "picture" => $_POST['product_url'] ?? '',
                "comment" => $data['comment'],
                "properties" => [[
                    "name" => $data['properties_name'] ?? '',
                    "value" => $data['properties_value'] ?? ''
                ]]
            ]]
        ];

        $ch = curl_init("https://openapi.keycrm.app/v1/order");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Bearer ' . $token
            ]
        ]);
        $res = curl_exec($ch);
        if ($res === false) {
            throw new Exception('KeyCRM order request failed: ' . curl_error($ch));
        }
        curl_close($ch);
    }

    /**
     * Создание лида в KeyCRM
     *
     * @param string $token
     * @param string $sourceId
     * @param string $pipelineId
     * @param array $data
     * @throws Exception
     */
    public function sendToKeyCrmLead(string $token, string $sourceId, string $pipelineId, array $data): void
    {
        $payload = [
            "title" => "Нове замовлення",
            "source_id" => $sourceId,
            "pipeline_id" => $pipelineId,
            "contact" => [
                "full_name" => $data['name'],
                "email" => $data['email'],
                "phone" => $data['phone']
            ],
            "utm_source" => $_SESSION['utms']['utm_source'] ?? '',
            "utm_medium" => $_SESSION['utms']['utm_medium'] ?? '',
            "utm_campaign" => $_SESSION['utms']['utm_campaign'] ?? '',
            "utm_term" => $_SESSION['utms']['utm_term'] ?? '',
            "utm_content" => $_SESSION['utms']['utm_content'] ?? '',
            "products" => [[
                "price" => $data['product_price'],
                "quantity" => $data['count'],
                "name" => $data['product_title'],
                "picture" => $_POST['product_url'] ?? ''
            ]]
        ];

        $ch = curl_init("https://openapi.keycrm.app/v1/pipelines/cards");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Bearer ' . $token
            ]
        ]);
        $res = curl_exec($ch);
        if ($res === false) {
            throw new Exception('KeyCRM lead request failed: ' . curl_error($ch));
        }
        curl_close($ch);
    }

    /**
     * Отправка заказа в EbashCRM
     *
     * @param string $token
     * @param string $url
     * @param string $office
     * @param array $data
     * @throws Exception
     */
    public function sendToEbashCrm(string $token, string $url, string $office, array $data): void
    {
        $products = [
            [
                'product_id' => $data['product_id'],
                'price' => $data['product_price'],
                'count' => $data['count'],
            ]
        ];

        $payload = [
            'key' => $token,
            'order_id' => number_format(round(microtime(true) * 10), 0, '.', '') . rand(10000, 99999),
            'country' => 'UA',
            'office' => $office,
            'products' => urlencode(serialize($products)),
            'bayer_name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? '',
            'comment' => $data['comment'],
            'delivery' => $data['delivery'] ?? '1',
            'delivery_adress' => $data['delivery_adress'] ?? 'Київ, вул. Хрещатик 1',
            'payment' => $data['payment'] ?? '1',
            'site_url' => $data['website'] ?? ($_SERVER['SERVER_NAME'] ?? ''),
            'utm_source' => $data['utm_source'] ?? ($_SESSION['utms']['utm_source'] ?? ''),
            'utm_medium' => $data['utm_medium'] ?? ($_SESSION['utms']['utm_medium'] ?? ''),
            'utm_campaign' => $data['utm_campaign'] ?? ($_SESSION['utms']['utm_campaign'] ?? ''),
            'utm_term' => $data['utm_term'] ?? ($_SESSION['utms']['utm_term'] ?? ''),
            'utm_content' => $data['utm_content'] ?? ($_SESSION['utms']['utm_content'] ?? ''),
            'additional_1' => $data['additional_1'] ?? '',
            'additional_2' => $data['additional_2'] ?? '',
            'additional_3' => $data['additional_3'] ?? '',
            'additional_4' => $data['additional_4'] ?? '',
        ];

        $ch = curl_init(rtrim($url, '/') . '/api/addNewOrder.html');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
        ]);
        $res = curl_exec($ch);
        if ($res === false) {
            throw new Exception('EbashCRM request failed: ' . curl_error($ch));
        }
        curl_close($ch);
    }

    /**
     * Отправка заказа в KeepinCRM
     *
     * @param string $token
     * @param array $data
     * @return string JSON response
     * @throws Exception
     */
    public function sendToKeepinCRM(string $token, array $data): string
    {
        $payload = [
            'title' => '#' . rand(100, 999) . ' - Замовлення із сайту',
            'total' => (float)$data['product_price'] * (int)$data['count'],
            'currency' => 'UAH',
            'stage_id' => 6,
            'source_id' => 5,
            'funnel_id' => 1,
            'client_attributes' => [
                'person' => $data['name'],
                'email' => $data['email'],
                'status_id' => 1,
                'lead' => false,
                'phones' => [$data['phone']],
                'custom_fields' => [[
                    'name' => 'Адреса',
                    'value' => $data['delivery_adress']
                ]]
            ],
            'contractor_attributes' => [
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => preg_replace('/[^0-9]/', '', $data['phone'])
            ],
            'jobs_attributes' => [[
                'amount' => (int)$data['count'],
                'title' => $data['product_title'],
                'product_attributes' => [
                    'sku' => $data['product_id'],
                    'title' => $data['product_title'],
                    'price' => (float)$data['product_price'],
                    'currency' => 'UAH'
                ]
            ]],
            'custom_fields' => [[
                'name' => 'Тип оплати',
                'value' => $data['payment']
            ], [
                'name' => 'Тип доставки',
                'value' => $data['delivery']
            ]]
        ];

        $ch = curl_init('https://api.keepincrm.com/v1/agreements');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/json',
                'X-Auth-Token: ' . $token
            ]
        ]);
        $res = curl_exec($ch);
        if ($res === false) {
            throw new Exception('KeepinCRM request failed: ' . curl_error($ch));
        }
        curl_close($ch);

        return $res;
    }

    public function sendToBayerStat(string $bayerStatUrl, array $dataarray): array
    {
        return $this->sendToGoogleSheets($bayerStatUrl, $dataarray);
    }

    public function sendToVoipTimeOrder(
        string $apiKey,
        string $crmUrl,
        array $dataarray,
        string $shopId = '1',
        string $projectId = '1'
    ): array {
        $payload = [
            'full_name' => $dataarray['name'] ?? 'Не вказано',
            'price' => ((float) ($dataarray['product_price'] ?? 0)) * ((int) ($dataarray['count'] ?? 1)),
            'phone' => $dataarray['phone'] ?? '',
            'shop_id' => $shopId,
            'project_id' => $projectId,
            'comment' => $dataarray['comment'] ?? '',
            'domain' => $dataarray['website'] ?? '',
            'cart' => [
                [
                    'good_id' => $dataarray['product_id'] ?? '',
                    'selling_price' => $dataarray['product_price'] ?? 0,
                    'quantity' => (int) ($dataarray['count'] ?? 1),
                ],
            ],
        ];

        if (!empty($_SESSION['utms']['utm_source'])) {
            $payload['utm_source'] = $_SESSION['utms']['utm_source'];
        }
        if (!empty($_SESSION['utms']['utm_medium'])) {
            $payload['utm_medium'] = $_SESSION['utms']['utm_medium'];
        }
        if (!empty($_SESSION['utms']['utm_campaign'])) {
            $payload['utm_campaign'] = $_SESSION['utms']['utm_campaign'];
        }
        if (!empty($_SESSION['utms']['utm_term'])) {
            $payload['utm_term'] = $_SESSION['utms']['utm_term'];
        }
        if (!empty($_SESSION['utms']['utm_content'])) {
            $payload['utm_content'] = $_SESSION['utms']['utm_content'];
        }

        $ch = curl_init(rtrim($crmUrl, '/') . '/api/v2/order/create');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_TIMEOUT => 30,
        ]);
        $response = curl_exec($ch);
        $error = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response === false || $error !== '' || ($httpCode !== 200 && $httpCode !== 201)) {
            return [
                'status' => 'error',
                'message' => 'VoipTime request failed: HTTP ' . $httpCode . ' ' . $error,
            ];
        }

        return [
            'status' => 'success',
            'message' => 'Order sent successfully to VoipTime',
        ];
    }
	
}

<?php

declare(strict_types=1);

namespace App\ApiClients\OneC;

use App\Legacy\LegacySettings;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Throwable;

class OneCClient
{
    private const API_BASE_URL = "http://";
    private const CONTENT_TYPE = "text/plain;charset=UTF-8";
    private const API_POST_BILL_URL = '/postorders/';
    private const API_POST_ACT_URL = '/postacts/';
    private const API_POST_ACTS_STATUSES_URL = '/getstatusesacts/';
    private const TIMEOUT = 90;
    private const VERIFY = false;
    private Client $httpClient;

    public function __construct()
    {
        $this->httpClient = new Client([
            'base_uri' => self::API_BASE_URL,
            'headers' => [
                'Content-Type' => self::CONTENT_TYPE,
            ],
            'verify' => self::VERIFY,
            'timeout' => self::TIMEOUT,
            'auth' => [
                LegacySettings::OneCLogin(),
                LegacySettings::OneCPassword(),
            ],
        ]);
    }

    public function sendBill(array $billData): void
    {
        $data = '[
            {
            "ИНН": "' . $billData['inn'] . '",
            "НомерДоговора": "' . $billData['contract_number'] . '",
            "ДатаДоговора": "' . $billData['contract_date'] . '",
            "idКлиента": "' . $billData['client_id'] . '",
            "РасчетныйСчет": "' . $billData['bank_account_number'] . '",
            "БикБанка": "' . $billData['bic'] . '",
            "КоррСчет": "' . $billData['correspondent_account'] . '",
            "НомерЗаказа": "' . $billData['bill_number'] . '",
            "ДатаЗаказа": "' . $billData['bill_date'] . '",
            "СуммаЗаказа": "' . $billData['amount'] . '"
            }
        ]';

        Log::debug('Sending Bill to 1C (' . self::API_BASE_URL . self::API_POST_BILL_URL . ') data: ' . $data);

        try {
            $response = $this->httpClient->request('POST', self::API_POST_BILL_URL, ['body' => $data]);
            Log::debug('Bill was successfully sent to 1C. StatusCode: ' . $response->getStatusCode());
        } catch (Throwable $exception) {
            Log::error('Failed to send Bill to 1C: ' . $exception->getMessage() . PHP_EOL . 'StatusCode: ' . $exception->getCode());
            throw $exception;
        }
    }

    public function sendAct(array $actData): void
    {
        $data = '[
            {
            "ИНН": "' . $actData['inn'] . '",
            "НомерЗаказа": "' . $actData['bill_number'] . '",
            "НомерАкта": "' . $actData['act_number'] . '",
            "ДатаАкта": "' . $actData['act_date'] . '"
            }
        ]';

        Log::debug('Sending Act to 1C (' . self::API_BASE_URL . self::API_POST_ACT_URL . ') data: ' . $data);

        try {
            $response = $this->httpClient->request('POST', self::API_POST_ACT_URL, ['body' => $data]);
            Log::debug('Act was successfully sent to 1C. StatusCode: ' . $response->getStatusCode());
        } catch (Throwable $exception) {
            Log::error('Failed to send Act to 1C: ' . $exception->getMessage() . PHP_EOL . 'StatusCode: ' . $exception->getCode());
            throw $exception;
        }
    }

    public function getActsStatuses(string $dateFrom, string $dateTo): array
    {
        $actsStatuses = [];
        $data = '{
            "ДатаНачала": "' . $dateFrom . '",
            "ДатаОкончания": "' . $dateTo . '"
        }';
        Log::info('Retrieving acts statuses from 1C (' . self::API_BASE_URL . self::API_POST_ACTS_STATUSES_URL . ') data: ' . $data);
        try {
            $response = $this->httpClient->request('POST', self::API_POST_ACTS_STATUSES_URL, ['body' => $data]);
            $actsStatuses = json_decode($response->getBody()->getContents(), true);
            Log::info(count($actsStatuses) . ' acts statuses were successfully retrieved from 1C. StatusCode: ' . $response->getStatusCode());
        } catch (Throwable $exception) {
            Log::error('Failed to retrieve acts statuses from 1C: ' . $exception->getMessage() . PHP_EOL . 'StatusCode: ' . $exception->getCode());
            throw $exception;
        }
        return $actsStatuses;
    }
}

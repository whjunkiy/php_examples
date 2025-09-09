<?php

declare(strict_types=1);

namespace App\Services\Tasks;

use App\Legacy\EnKodMailId;
use App\Legacy\Roles;
use App\Models\EmailQueue;
use App\Models\ProviderCounters;
use App\Models\UsersRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class ParsedKeywordsAmountFailureAlert
{
    private const MAIL_SUBJECT = 'Unusual parsed keywords amount notification';
    private const AMOUNT_PERCENTS_LOWEST_RANGE_ALERT = 50;
    private const AMOUNT_PERCENTS_HIGHEST_RANGE_ALERT = 150;

    private string $mailText = 'We found some strange amount of parsed data in next cases:';
    private array $amounts;
    private array $amountsDiff;
    private array $providerKeywordsCounts = [
        'Yandex' => 0,
        'Google' => 0,
        'Wordstat' => 0,
        'Adwords' => 0,
    ];

    public function checkParsedKeywordsForUnusualAmount(): void
    {
        $redisKey = 'parsed-keywords-failure-amount-date';
        $checkDate = Redis::get($redisKey);
        $todayDate = now()->format('Y-m-d');

        if (!$checkDate || $checkDate != $todayDate) {
            Log::info('Checking amount of parsed keywords.');

            $this->getKeywordsAmountForNecessaryDates();
            $this->getKeywordsAmountDifference();

            if (!empty($unusualAmount = $this->getUnusualAmount())) {
                foreach ($unusualAmount as $amount) {
                    $currentValue  = $this->amounts[0][$amount['title']];
                    $previousValue = $this->amounts[$amount['weeksAgo']][$amount['title']];
                    if ($previousValue) {
                        Log::info('Found unusual amount for ' . $amount['title'] . '. It was ' . $previousValue . ' weeks ago: ' . $amount['weeksAgo'] . ', and now is: ' . $currentValue);

                        $this->mailText .= "<br />" . PHP_EOL
                            . 'Weeks ago: ' . $amount['weeksAgo'] . ', '
                            . 'Unusual amount in' . $amount['title'] . ' : '
                            . 'value: ' . $previousValue . ', current value: ' . $currentValue
                            . ' (' . $this->getDifferencePercents($previousValue, $currentValue) . ').';
                    } else {
                        Log::warning('Amount of parsed keywords is 0 for provider ' . $amount['title'] . ', weeks ago: ' . $amount['weeksAgo']);

                        $this->mailText .= "<br />" . PHP_EOL . 'Amount of parsed keywords is 0 for provider ' . $amount['title'] . ', weeks ago: ' . $amount['weeksAgo'];
                    }
                }

                $this->sendFailureAlert();
            } else {
                Log::info('No unusual amount of parsed keywords was detected for today.');
            }

            Redis::set($redisKey, $todayDate);
        } else {
            Log::info('Amount of parsed keywords had already checked today.');
        }
    }

    private function getDifferencePercents(int $previousValue, int $currentValue): ?string
    {
        if ($previousValue !== 0) {
            $difference = ($currentValue * 100) / $previousValue;
            $difference = round($difference, 2);

            if ($currentValue < $previousValue) {
                $difference = '-' . $difference . '%';
            } else {
                $difference = '+' . $difference . '%';
            }

            return $difference;
        }

        return null;
    }

    private function getKeywordsAmount(Carbon $date): array
    {
        $totalProviderKeywordsCounts = $this->providerKeywordsCounts;
        $fromDate = $date->format('Y-m-d') . ' 00:00:00';
        $toDate   = $date->format('Y-m-d') . ' 23:59:59';
        $providerCounts = ProviderCounters::getCounters($fromDate, $toDate);

        foreach ($providerCounts as $dateObj) {
            $totalProviderKeywordsCounts['Yandex']   += (int) $dateObj->seoapi_yandex + (int) $dateObj->seoutils_yandex + (int) $dateObj->xmlstock_yandex + (int) $dateObj->xmlriver_yandex + (int) $dateObj->yandexcloud + (int) $dateObj->yandexdelayed;
            $totalProviderKeywordsCounts['Google']   += (int) $dateObj->seoapi_google + (int) $dateObj->seoutils_google + (int) $dateObj->xmlstock_google + (int) $dateObj->xmlriver_google;
            $totalProviderKeywordsCounts['Wordstat'] += (int) $dateObj->seoutils_wordstat + (int) $dateObj->seoapi_wordstat;
            $totalProviderKeywordsCounts['Adwords']  += (int) $dateObj->seoutils_adwords;
        }

        return $totalProviderKeywordsCounts;
    }

    private function getKeywordsAmountDifference(): void
    {
        $this->amountsDiff = [
            1 => $this->providerKeywordsCounts,
            2 => $this->providerKeywordsCounts,
            3 => $this->providerKeywordsCounts,
        ];

        foreach ($this->amounts as $weeksAgo => $providerTypes) {
            if ($weeksAgo) {
                foreach ($providerTypes as $title => $amount) {
                    if ($amount) {
                        $this->amountsDiff[$weeksAgo][$title] = ($this->amounts[0][$title] * 100) / $amount;
                    } else {
                        $this->amountsDiff[$weeksAgo][$title] = null;
                    }
                }
            }
        }
    }

    private function getKeywordsAmountForNecessaryDates(): void
    {
        $this->amounts = [
            0 => $this->getYesterdayAmount(),
            1 => $this->getSubWeeksAmount(1),
            2 => $this->getSubWeeksAmount(2),
            3 => $this->getSubWeeksAmount(3),
        ];
    }

    private function getSubWeeksAmount(int $weeksAgo): array
    {
        return $this->getKeywordsAmount(now()->subWeeks($weeksAgo)->subDay());
    }

    private function getUnusualAmount(): array
    {
        $unusualAmount = [];

        foreach ($this->amountsDiff as $countForWeek => $provider) {
            foreach ($provider as $title => $amount) {
                if ($amount !== null && ($amount < self::AMOUNT_PERCENTS_LOWEST_RANGE_ALERT || $amount > self::AMOUNT_PERCENTS_HIGHEST_RANGE_ALERT)) {
                    $unusualAmount[] = ['title' => $title, 'weeksAgo' => $countForWeek];
                }
            }
        }

        return $unusualAmount;
    }

    private function getYesterdayAmount(): array
    {
        return $this->getKeywordsAmount(now()->subDays());
    }

    private function sendFailureAlert(): void
    {
        Log::info('Unusual amount of parsed data was found, sending emails to users with role failure alert.');

        $usersToSend = UsersRoles::select('uid')->where('rid', Roles::FailureAlert)->get();

        foreach ($usersToSend as $userToSend) {
            EmailQueue::addEmail(EnKodMailId::ParsedKeywordsAmountFailureAlert, $userToSend->uid, [self::MAIL_SUBJECT, $this->mailText]);
        }
    }
}

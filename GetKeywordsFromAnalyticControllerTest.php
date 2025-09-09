<?php

namespace Tests\Feature\Ajax\Tasks\RankTracker;

use App\Enums\RankTrackerKeywords;
use App\Enums\SearchEngine;
use App\Http\Middleware\Authenticate;
use App\Http\Middleware\CheckAllowedRoles;
use App\Services\Tasks\RankTracker\RankTrackerYmGscService;
use Illuminate\Http\Response;
use Tests\TestCase;
use Mockery\MockInterface;

class GetKeywordsFromAnalyticControllerTest extends TestCase
{
    public function testPost(): void
    {
        $keywords = [
            [
                "keyword" => "keyword",
                "visits" => 0,
                "landingPage" => "url",
            ],
        ];

        $mock = $this->partialMock(
            RankTrackerYmGscService::class,
            function (MockInterface $mock) use ($keywords) {
                $mock->shouldReceive('getKeywords')->andReturn($keywords);
            }
        );
        $this->app->bind(RankTrackerYmGscService::class, fn () => $mock);

        $routeParameters = [
            'databaseid' => 1,
            'type' => SearchEngine::Yandex,
            'site' => 'test.com',
            'period' => RankTrackerKeywords::AnalyticPeriodMonth,
        ];
        $this->withoutMiddleware(Authenticate::class)
            ->withoutMiddleware(CheckAllowedRoles::class)
            ->post(route('get-keywords-from-analytic'), $routeParameters)
            ->assertStatus(Response::HTTP_OK)
            ->assertJsonStructure(['*' => ['keyword', 'visits', 'landingPage']]);
    }
}

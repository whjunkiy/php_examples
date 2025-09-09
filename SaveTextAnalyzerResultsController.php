<?php

namespace App\Http\Controllers;

use App\Legacy\ProjectStatus;
use App\Models\TextAnalyzerBadResponses;
use App\Models\TextAnalyzerCompetitorsTexts;
use App\Models\TextAnalyzerDevResult;
use App\Models\TextAnalyzerProjectResults;
use App\Models\TextAnalyzerResult;
use App\Models\TextAnalyzerSelectedUrlsResult;
use App\Models\TextAnalyzerTask;
use App\Services\Tasks\TextAnalyzer\TextAnalyzerSelectedUrlService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SaveTextAnalyzerResultsController extends Controller
{
    public function save(Request $request): string
    {
        $data = $request->json()->all();

        $projectId = (int) $data['projectId'];
        Log::withContext([
            'projectid' => $projectId,
        ]);
        Log::info('Saving results');
        $result = $data['result'];

        foreach ($data['result']['htmlAnalysisResult'] as $urlResult) {
            if ($urlResult['isContentParsed'] === false) {
                TextAnalyzerBadResponses::updateOrCreate(
                    [
                        'projectid' => $projectId,
                        'url' => $urlResult['url'],
                    ],
                    [
                        'project_id' => $projectId,
                        'url' => $urlResult['url'],
                        'bad_response' => TextAnalyzerBadResponses::getBadResponseType($urlResult['html'], $urlResult['title'], $urlResult['responseCode']),
                    ]
                );
            }
        }

        $resultStr = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        TextAnalyzerResult::updateOrCreate(
            ['project_id' => $projectId],
            [
                'project_id' => $projectId,
                'result' => $resultStr,
            ]
        );

        if (!empty($data['devResult'])) {
            TextAnalyzerDevResult::updateOrCreate(
                ['project_id' => $projectId],
                [
                    'project_id' => $projectId,
                    'result' => $data['devResult'],
                ]
            );
        }

        if (!empty($data['competitorsTextsAndCounts'])) {
            foreach ($data['competitorsTextsAndCounts'] as $url => $textAndCounts) {
                TextAnalyzerCompetitorsTexts::updateOrInsert([
                    'projectid' => $projectId,
                    'url' => $url,
                ], [
                    'text' => $textAndCounts['text'],
                    'counts' => json_encode($textAndCounts['counts'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                ]);
            }
        }

        $task = TextAnalyzerTask::find($projectId);

        if (filled($data['selectedCompetitorsResult'] ?? [])) {
            $defaultSelectedUrls = $data['selectedCompetitorsResult']['urls'];
            $selectedUrlService = app()->make(TextAnalyzerSelectedUrlService::class);
            $selectedUrlService->updateSelectedUrls($task, $defaultSelectedUrls);

            $defaultSelectedResultStr = json_encode($data['selectedCompetitorsResult'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            TextAnalyzerSelectedUrlsResult::updateOrCreate(
                ['project_id' => $projectId],
                [
                    'project_id' => $projectId,
                    'result' => $defaultSelectedResultStr,
                ]
            );
        }

        $task->setUrlAwaitingRecalculation(null);

        TextAnalyzerProjectResults::deleteResults($projectId);
        TextAnalyzerTask::setStatus($projectId, ProjectStatus::Done, true);
        Log::info('Results saved OK');
        return 'OK';
    }
}

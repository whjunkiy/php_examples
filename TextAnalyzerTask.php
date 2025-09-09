<?php

namespace App\Models;

use App\Legacy\ProjectStatus;
use App\Legacy\RushTime;
use App\Legacy\UrlUtil;
use App\Models\Tasks\TextAnalyzer\TextAnalyzerArticle;
use App\Models\Tasks\TextAnalyzer\TextAnalyzerArticleStructure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @mixin IdeHelperTextAnalyzerTask
 */
class TextAnalyzerTask extends Model
{
    protected $table = 'r2stat_textanalyzer_projects';

    public $timestamps = false;
    protected $primaryKey = 'uid';

    protected $fillable = [
        'name',
        'clientid',
        'priority',
        'regionid',
        'device',
        'statusid',
        'created',
        'deleted',
        'mainqueries',
        'optionqueries',
        'textreportstart',
        'textreportend',
        'samplefile',
        'sampleurl',
        'kwcount',
        'needdocx',
        'language',
        'yandex',
        'google',
        'mainkeyword',
        'provider',
        'residential_proxy',
        'is_dev_role',
    ];

    protected $casts = [
        'selected_urls' => 'array',
        'is_dev_role' => 'boolean',
    ];

    public function result(): HasOne
    {
        return $this->hasOne(TextAnalyzerResult::class, 'project_id', 'uid');
    }

    public function devResult(): HasOne
    {
        return $this->hasOne(TextAnalyzerDevResult::class, 'project_id', 'uid');
    }

    public function competitorsTexts(): HasMany
    {
        return $this->HasMany(TextAnalyzerCompetitorsTexts::class, 'projectid', 'uid');
    }

    public function selectedUrlsResult(): HasOne
    {
        return $this->hasOne(TextAnalyzerSelectedUrlsResult::class, 'project_id', 'uid');
    }

    public function article(): HasOne
    {
        return $this->hasOne(TextAnalyzerArticle::class, 'projectid', 'uid');
    }

    public function articleStructure(): HasOne
    {
        return $this->hasOne(TextAnalyzerArticleStructure::class, 'projectid', 'uid');
    }

    public function setPriority(int $priority): void
    {
        $this->priority = $priority;
        $this->save();
    }

    public function setTop10ProjectId(int $top10ProjectId): void
    {
        $this->top10_id = $top10ProjectId;
        $this->save();
    }

    public function setMainQueries(string $mainQueries): void
    {
        $this->mainqueries = $mainQueries;
        $this->save();
    }

    public static function getProjectsInStatus(array $statuses): Collection
    {
        return self::query()->whereIn('statusid', $statuses)->get();
    }

    public static function getProjects(array $projectIds, array $fields = ['*']): array
    {
        return self::select($fields)->whereIn('uid', $projectIds)->get()->all();
    }

    public static function addProject(array $data): int
    {
        return self::create($data)->uid;
    }

    public static function restart(int $projectId, ?string $sampleFile, ?string $sampleUrl): void
    {
        self::where('uid', $projectId)->update([
            'statusid'   => ProjectStatus::InQueue,
            'samplefile' => $sampleFile,
            'sampleurl'  => $sampleUrl,
        ]);
    }

    public static function setStatus(int $projectId, int $statusId, bool $setFinishTime = false): void
    {
        $data['statusid'] = $statusId;
        if ($setFinishTime) {
            $data['finished'] = RushTime::getMoscowTimeNow();
        }

        self::where('uid', $projectId)->update($data);
    }

    public function getTop20UrlPositions(): array
    {
        $mainKeyword = $this->mainkeyword;

        if ($mainKeyword) {
            $mainQueries = json_decode($this->mainqueries, true);

            return collect($mainQueries)
                ->mapWithKeys(fn ($mainQuery) => [$mainQuery['text'] => collect($mainQuery['main_urls'])])
                ->get($mainKeyword)
                ->mapWithKeys(fn ($url, $positionStartsWithZero) => [$url => $positionStartsWithZero + 1])
                ->toArray();
        } else {
            $textAnalyzerResult = TextAnalyzerResult::getResultByTaskId($this->uid);
            return collect($textAnalyzerResult['htmlAnalysisResult'])
                ->mapWithKeys(fn ($item, $positionStartsWithZero) => [$item['url'] => $positionStartsWithZero + 1])
                ->toArray();
        }
    }

    public function getKeywords(): Collection
    {
        $mainQueriesArray = json_decode($this->mainqueries);
        $keywordsFromOptionQueriesArray = json_decode($this->optionqueries);

        $keywordsFromMainQueriesArray = collect($mainQueriesArray)->map(fn ($item) => $item->text)->toArray();

        $keywords = array_unique(array_merge($keywordsFromMainQueriesArray, $keywordsFromOptionQueriesArray));

        return collect($keywords)->mapWithKeys(fn ($item) => [(string) $item => (string) $item]);
    }

    public function getAdditionalKeywords(): Collection
    {
        return $this->getKeywords()->filter(fn ($item) => $item !== $this->mainkeyword);
    }

    public function setUrlAwaitingRecalculation(?string $url): void
    {
        if ($url === null || UrlUtil::isUrlValid($url)) {
            $this->url_awaiting_recalculation = $url;
            $this->save();
        }
    }

    public function setGuestLinkAccess(bool $access): void
    {
        $this->guest_link_access = $access;
        $this->save();
    }
}

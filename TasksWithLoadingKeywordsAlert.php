<?php

declare(strict_types=1);

namespace App\Services\Tasks;

use App\Legacy\EnKodMailId;
use App\Legacy\ProjectStatus;
use App\Legacy\ProjectTypeNames;
use App\Legacy\ProjectTypes;
use App\Legacy\Roles;
use App\Models\EmailQueue;
use App\Models\UsersRoles;
use App\Services\ProjectService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class TasksWithLoadingKeywordsAlert
{
    private const LOADING_KEYWORDS_TIME = 15;
    private string $mailSubject = 'Tasks is in status loading keywords more than ' . self::LOADING_KEYWORDS_TIME . ' minutes.';
    private string $mailText = 'There are tasks in status loading keywords more than ' . self::LOADING_KEYWORDS_TIME . ' minutes:<br />' . PHP_EOL;
    private string $redisKey = 'tasks-with-loading-keywords-status';

    private function isTaskInStatusLoadingKeywordsOvertime(int $time): bool
    {
        if ((time() - $time) >= self::LOADING_KEYWORDS_TIME * 60) {
            return true;
        }

        return false;
    }

    public function checkTasksWithLoadingKeywordsStatus(): void
    {
        $overtimeTasksInStatusLoadingKeywords = false;
        $tasksToSaveInRedis = [];
        $tasksPreviouslyInStatusLoadingKeywords = Redis::get($this->redisKey);

        if ($tasksPreviouslyInStatusLoadingKeywords) {
            $tasksPreviouslyInStatusLoadingKeywords = json_decode($tasksPreviouslyInStatusLoadingKeywords, true);
        } else {
            $tasksPreviouslyInStatusLoadingKeywords = [];
        }

        $tasksToMail = [];

        foreach (ProjectTypes::getAllProjectTypes() as $projectTypeId) {
            $table = ProjectService::getTableForProjectType($projectTypeId);
            $projectType = __(ProjectTypeNames::getNameEN($projectTypeId));
            $amountOfTasks = 0;

            $tasksCurrentlyInStatusLoadingKeywords = DB::table($table)
                ->select(['uid'])
                ->where('statusid', '=', ProjectStatus::LoadingKeywords)
                ->where('deleted', '=', 0)
                ->get()
                ->toArray();

            foreach ($tasksCurrentlyInStatusLoadingKeywords as $taskCurrentlyInStatusLoadingKeywords) {
                if (isset($tasksPreviouslyInStatusLoadingKeywords[$projectTypeId][$taskCurrentlyInStatusLoadingKeywords->uid])) {
                    $taskInStatusLoadingKeywordsTime = $tasksPreviouslyInStatusLoadingKeywords[$projectTypeId][$taskCurrentlyInStatusLoadingKeywords->uid];
                    $tasksToSaveInRedis[$projectTypeId][$taskCurrentlyInStatusLoadingKeywords->uid] = $taskInStatusLoadingKeywordsTime;
                    if ($this->isTaskInStatusLoadingKeywordsOvertime($taskInStatusLoadingKeywordsTime)) {
                        $amountOfTasks++;
                        $tasksToMail[] = $projectTypeId . '_' . $taskCurrentlyInStatusLoadingKeywords->uid;
                    }
                } else {
                    if (!isset($tasksToSaveInRedis[$projectTypeId])) {
                        $tasksToSaveInRedis[$projectTypeId] = [];
                    }
                    $tasksToSaveInRedis[$projectTypeId][$taskCurrentlyInStatusLoadingKeywords->uid] = time();
                }
            }

            if ($amountOfTasks) {
                $overtimeTasksInStatusLoadingKeywords = true;
                $this->mailText .= "[$projectType]: [" . $amountOfTasks . "] <br />" . PHP_EOL;
            }
        }

        $tasksToSaveInRedis['tasksToMail'] = $tasksToMail;

        Redis::set($this->redisKey, json_encode($tasksToSaveInRedis, JSON_UNESCAPED_UNICODE), 'EX', self::LOADING_KEYWORDS_TIME * 60);

        if ($overtimeTasksInStatusLoadingKeywords &&
            $this->isNewTasksWasAdded($tasksToMail, $tasksPreviouslyInStatusLoadingKeywords['tasksToMail'] ?? [])) {
            $this->sendFailureAlert();
        }
    }

    private function isNewTasksWasAdded(array $tasksToMail, array $tasksWasMailed): bool
    {
        foreach ($tasksToMail as $taskToMail) {
            if (!in_array($taskToMail, $tasksWasMailed)) {
                return true;
            }
        }

        return false;
    }

    private function sendFailureAlert(): void
    {
        Log::info('There are new tasks are in status loading keywords more than ' . self::LOADING_KEYWORDS_TIME . ' minutes, sending emails to users with role failure alert');
        $usersToSend = UsersRoles::select('uid')->where('rid', Roles::FailureAlert)->get();
        foreach ($usersToSend as $userToSend) {
            EmailQueue::addEmail(EnKodMailId::ParsedKeywordsAmountFailureAlert, $userToSend->uid, [$this->mailSubject, $this->mailText]);
        }
    }
}

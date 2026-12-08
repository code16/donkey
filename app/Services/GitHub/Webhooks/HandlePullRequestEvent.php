<?php

namespace App\Services\GitHub\Webhooks;

use App\Actions\StartReview;
use App\Actions\SyncPullRequest;
use App\Enums\ReviewTrigger;
use App\Enums\WebhookEventStatus;
use App\Jobs\BuildRepositoryGraph;
use App\Jobs\CollectFindingFeedback;
use App\Jobs\GenerateRepositoryDocumentation;
use App\Jobs\ScanRepositoryDependencies;
use App\Models\GithubInstallation;
use App\Models\PullRequest;
use App\Models\Repository;
use App\Models\WebhookEvent;
use App\Services\GitHub\PullRequestClient;

/**
 * Keeps pull requests in sync and starts automatic reviews when new code is pushed.
 */
class HandlePullRequestEvent
{
    /**
     * Actions that bring new code (or make the PR reviewable) and should trigger an auto-review.
     */
    private const REVIEWABLE_ACTIONS = ['opened', 'reopened', 'synchronize', 'ready_for_review'];

    /**
     * Commit message markers GitHub honours to skip CI; auto-review skips them too.
     */
    private const SKIP_CI_PATTERN = '/\[(skip ci|ci skip|no ci|skip actions|actions skip)\]|^skip-checks:\s*true$/im';

    public function __construct(private SyncPullRequest $syncPullRequest, private StartReview $startReview, private PullRequestClient $client)
    {
    }

    public function handle(?GithubInstallation $installation, WebhookEvent $event): WebhookEventStatus
    {
        $payload = $event->payload;
        $repository = $installation?->repositories()->with('organization')->firstWhere('github_id', $payload['repository']['id'] ?? 0);

        if ($repository === null || !isset($payload['pull_request'])) {
            return WebhookEventStatus::Ignored;
        }

        $pullRequest = $this->syncPullRequest->handle($repository, $payload['pull_request']);

        if (
            in_array($event->action, self::REVIEWABLE_ACTIONS, true)
            && $pullRequest->isOpen()
            && !$pullRequest->is_draft
            && !$pullRequest->auto_review_paused
            && $repository->autoReviewEnabled()
            && $repository->pullRequestMatchesAutoReviewConditions($this->withIncrementalChangedFiles($repository, $pullRequest, $payload['pull_request']))
            && !$this->headCommitSkipsCi($pullRequest)
        ) {
            $this->startReview->handle($pullRequest, ReviewTrigger::Auto, $payload['sender']['login'] ?? null);
        }

        if ($event->action === 'closed') {
            CollectFindingFeedback::dispatch($pullRequest)->delay(now()->addMinute());
        }

        $mergeCommit = $payload['pull_request']['merge_commit_sha'] ?? null;

        if ($event->action === 'closed' && $pullRequest->state === 'merged' && $pullRequest->base_ref === $repository->default_branch && is_string($mergeCommit)) {
            BuildRepositoryGraph::dispatch($repository, $mergeCommit);

            if ($repository->auto_docs_enabled) {
                GenerateRepositoryDocumentation::dispatchFor($repository);
            }
        }

        if ($event->action === 'closed' && $pullRequest->state === 'merged' && $pullRequest->base_ref === $repository->securityBranch()) {
            ScanRepositoryDependencies::dispatch($repository);
        }

        return WebhookEventStatus::Processed;
    }

    /**
     * Once a pull request was reviewed, auto-reviews only cover the files changed since, so the file count condition does too.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withIncrementalChangedFiles(Repository $repository, PullRequest $pullRequest, array $payload): array
    {
        if (!isset($repository->effectiveAutoReviewConditions()['min_changed_files']) || $pullRequest->last_reviewed_sha === null || $pullRequest->last_reviewed_sha === $pullRequest->head_sha) {
            return $payload;
        }

        // A failed comparison or a force-push (diverged) falls back to the whole pull request, like the review itself.
        $comparison = rescue(fn () => $this->client->compare($pullRequest, $pullRequest->last_reviewed_sha, $pullRequest->head_sha));

        if (($comparison['status'] ?? null) === 'ahead') {
            $payload['changed_files'] = count($comparison['files']);
        }

        return $payload;
    }

    private function headCommitSkipsCi(PullRequest $pullRequest): bool
    {
        // Unknown message: review rather than silently skip.
        $message = rescue(fn () => $this->client->commitMessage($pullRequest, $pullRequest->head_sha), '');

        return preg_match(self::SKIP_CI_PATTERN, $message) === 1;
    }
}

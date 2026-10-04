<?php

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\RecipeMarketComment;
use App\Models\RecipeMarketCommentReport;
use App\Models\RecipeMarketListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecipeMarketCommentService
{
    public function __construct(private readonly RecipeMarketService $market, private readonly AuditLogService $audit)
    {
    }

    public function create(RecipeMarketListing $listing, string $body, User $actor): RecipeMarketComment
    {
        return DB::transaction(function () use ($listing, $body, $actor): RecipeMarketComment {
            $this->assertPublic($listing, $actor);
            $comment = RecipeMarketComment::query()->create(['recipe_market_listing_id' => $listing->id, 'user_id' => $actor->id, 'body' => $body]);
            $this->audit->record(AuditAction::MarketComment, 'RECIPE_MARKET_COMMENT', $comment->id, [], ['status' => 'VISIBLE'], [], $actor);
            return $comment->fresh('user.marketProfile');
        });
    }

    public function update(RecipeMarketComment $comment, string $body, User $actor): RecipeMarketComment
    {
        return DB::transaction(function () use ($comment, $body, $actor): RecipeMarketComment {
            $comment = RecipeMarketComment::query()->lockForUpdate()->findOrFail($comment->id);
            if ($comment->user_id !== $actor->id || $comment->status !== 'VISIBLE' || $comment->created_at->lt(now()->subHours(24))) {
                abort(403);
            }
            $comment->edits()->create(['edited_by' => $actor->id, 'previous_body' => $comment->body, 'edited_at' => now()]);
            $comment->update(['body' => $body]);
            $this->audit->record(AuditAction::MarketComment, 'RECIPE_MARKET_COMMENT', $comment->id, [], ['edited' => true], [], $actor);
            return $comment->fresh();
        });
    }

    public function hide(RecipeMarketComment $comment, ?string $reason, User $actor, bool $moderator = false): RecipeMarketComment
    {
        return DB::transaction(function () use ($comment, $reason, $actor, $moderator): RecipeMarketComment {
            $comment = RecipeMarketComment::query()->lockForUpdate()->findOrFail($comment->id);
            if ($moderator) {
                if (! $actor->hasAnyRole(['ADMIN', 'OWNER']) || blank($reason)) {
                    abort(403);
                }
                $status = 'HIDDEN_BY_MODERATOR';
            } else {
                if ($comment->user_id !== $actor->id) {
                    abort(403);
                }
                $status = 'HIDDEN_BY_AUTHOR';
            }
            $comment->update(['status' => $status, 'hidden_reason' => $reason, 'hidden_by' => $actor->id, 'hidden_at' => now()]);
            $this->audit->record(AuditAction::MarketCommentModerate, 'RECIPE_MARKET_COMMENT', $comment->id, [], ['status' => $status, 'reason' => $reason], [], $actor);
            return $comment->fresh();
        });
    }

    public function report(RecipeMarketComment $comment, array $data, User $actor): RecipeMarketCommentReport
    {
        return DB::transaction(function () use ($comment, $data, $actor): RecipeMarketCommentReport {
            $comment = RecipeMarketComment::query()->with('listing')->lockForUpdate()->findOrFail($comment->id);
            $this->assertPublic($comment->listing, $actor);
            if ($comment->status !== 'VISIBLE' || $comment->reports()->where('reporter_user_id', $actor->id)->whereIn('status', ['OPEN', 'UNDER_REVIEW'])->exists()) {
                throw ValidationException::withMessages(['comment' => '通報できないコメントです。']);
            }
            $report = $comment->reports()->create($data + ['reporter_user_id' => $actor->id]);
            $this->audit->record(AuditAction::MarketCommentReport, 'RECIPE_MARKET_COMMENT_REPORT', $report->id, [], ['status' => 'OPEN'], [], $actor);
            return $report;
        });
    }

    public function resolve(RecipeMarketCommentReport $report, string $status, string $reason, User $actor): RecipeMarketCommentReport
    {
        return DB::transaction(function () use ($report, $status, $reason, $actor): RecipeMarketCommentReport {
            if (! $actor->hasAnyRole(['ADMIN', 'OWNER'])) {
                abort(403);
            }
            $report = RecipeMarketCommentReport::query()->lockForUpdate()->findOrFail($report->id);
            $before = $report->status;
            $report->update(['status' => $status, 'resolution_reason' => $reason, 'resolved_by' => $actor->id, 'resolved_at' => now()]);
            $report->actions()->create(['actor_user_id' => $actor->id, 'from_status' => $before, 'to_status' => $status, 'reason' => $reason, 'created_at' => now()]);
            $this->audit->record(AuditAction::MarketCommentReport, 'RECIPE_MARKET_COMMENT_REPORT', $report->id, ['status' => $before], ['status' => $status, 'reason' => $reason], [], $actor);
            return $report->fresh('actions');
        });
    }

    private function assertPublic(RecipeMarketListing $listing, User $actor): void
    {
        if ($actor->status->value !== 'ACTIVE' || ! $this->market->publicQuery()->whereKey($listing->id)->exists()) {
            throw ValidationException::withMessages(['listing' => '公開中のListingではありません。']);
        }
    }
}

<?php

namespace App\Services;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SuggestionService
{
    public function getSuggestions(Quiz $currentQuiz, ?int $userId): Collection
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite') {
            $connection->getPdo()->sqliteCreateFunction(
                'log10',
                static fn (float $value): float => log10($value),
                1,
            );
        }

        $statsTerm = 'CASE WHEN ? < 10 OR candidate.runs_count < 10 THEN 0.5 '
            .'ELSE 1 - ABS((? * 1.0) / NULLIF(?, 0) '
            .'- (candidate.passes_count * 1.0) / NULLIF(candidate.runs_count, 0)) END';

        $candidates = DB::table('quizzes as candidate')
            ->join('users as creator', 'creator.id', '=', 'candidate.user_id')
            ->where('candidate.status', 'published')
            ->where('candidate.is_listed', true)
            ->where('candidate.id', '!=', $currentQuiz->id)
            ->when($userId !== null, function ($query) use ($userId) {
                $query->whereNotExists(function ($subquery) use ($userId) {
                    $subquery->selectRaw('1')
                        ->from('quiz_user_stats')
                        ->whereColumn('quiz_user_stats.quiz_id', 'candidate.id')
                        ->where('quiz_user_stats.user_id', $userId)
                        ->where('quiz_user_stats.passed', true);
                });
            })
            ->select('candidate.*')
            ->selectRaw('creator.name AS suggestion_creator_name')
            ->selectRaw('creator.avatar_url AS suggestion_creator_avatar_url')
            ->selectRaw(
                '(SELECT COUNT(*) FROM questions WHERE questions.quiz_id = candidate.id) AS questions_count'
            )
            ->selectRaw(
                '(? * CASE WHEN candidate.user_id = ? THEN 1 ELSE 0 END) '
                .' + (? * '.$statsTerm.') '
                .' + (? * LOG10(1 + candidate.upvotes_count)) AS suggestion_score',
                [
                    (float) config('quiz.suggestion_w_author', 3),
                    $currentQuiz->user_id,
                    (float) config('quiz.suggestion_w_stats', 2),
                    $currentQuiz->runs_count,
                    $currentQuiz->passes_count,
                    $currentQuiz->runs_count,
                    (float) config('quiz.suggestion_w_votes', 1),
                ],
            );

        $rankedCandidates = DB::query()
            ->fromSub($candidates, 'scored')
            ->select('scored.*')
            ->selectRaw(
                'ROW_NUMBER() OVER (PARTITION BY scored.user_id '
                .'ORDER BY scored.suggestion_score DESC, scored.id ASC) AS creator_position'
            );

        return DB::query()
            ->fromSub($rankedCandidates, 'ranked')
            ->where('ranked.creator_position', '<=', 3)
            ->orderByDesc('ranked.suggestion_score')
            ->orderBy('ranked.id')
            ->limit(12)
            ->get()
            ->map(function (object $row): Quiz {
                $attributes = (array) $row;
                unset(
                    $attributes['suggestion_score'],
                    $attributes['suggestion_creator_name'],
                    $attributes['suggestion_creator_avatar_url'],
                    $attributes['creator_position'],
                );

                $quiz = (new Quiz)->newFromBuilder($attributes);
                $creator = (new User)->newFromBuilder([
                    'id' => $row->user_id,
                    'name' => $row->suggestion_creator_name,
                    'avatar_url' => $row->suggestion_creator_avatar_url,
                ]);
                $quiz->setRelation('user', $creator);

                return $quiz;
            });
    }
}

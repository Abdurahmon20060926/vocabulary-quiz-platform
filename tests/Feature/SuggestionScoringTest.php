<?php

use App\Models\Quiz;
use App\Models\QuizUserStat;
use App\Models\User;
use App\Services\SuggestionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function makeSuggestionScoringUser(): User
{
    return User::create([
        'google_id' => 'score_'.Str::random(10),
        'name' => 'Scoring Creator',
        'email' => Str::random(10).'@score.example',
    ]);
}

function makeSuggestionScoringQuiz(
    User $creator,
    int $runs,
    int $passes,
    int $upvotes = 0,
    bool $isListed = true,
    string $status = 'published',
): Quiz {
    return Quiz::create([
        'ulid' => strtolower(Str::ulid()),
        'user_id' => $creator->id,
        'title' => 'Suggestion score test',
        'mode' => 'strict',
        'seconds_per_question' => 10,
        'status' => $status,
        'is_listed' => $isListed,
        'runs_count' => $runs,
        'passes_count' => $passes,
        'upvotes_count' => $upvotes,
    ]);
}

function referenceSuggestionIds(Quiz $currentQuiz, ?int $userId): array
{
    $currentPassRate = $currentQuiz->runs_count >= 10
        ? $currentQuiz->passes_count / $currentQuiz->runs_count
        : 0.5;

    $candidates = Quiz::query()
        ->where('status', 'published')
        ->where('is_listed', true)
        ->where('id', '!=', $currentQuiz->id)
        ->when($userId, function ($query) use ($userId) {
            $query->whereNotIn('id', function ($subquery) use ($userId) {
                $subquery->select('quiz_id')
                    ->from('quiz_user_stats')
                    ->where('user_id', $userId)
                    ->where('passed', true);
            });
        })
        ->get();

    $scored = $candidates->map(function (Quiz $quiz) use ($currentQuiz, $currentPassRate) {
        $statsTerm = $currentQuiz->runs_count < 10 || $quiz->runs_count < 10
            ? 0.5
            : 1 - abs($currentPassRate - $quiz->passes_count / $quiz->runs_count);

        return [
            'quiz' => $quiz,
            'score' => (float) config('quiz.suggestion_w_author', 3)
                * ($quiz->user_id === $currentQuiz->user_id ? 1 : 0)
                + (float) config('quiz.suggestion_w_stats', 2) * $statsTerm
                + (float) config('quiz.suggestion_w_votes', 1) * log10(1 + $quiz->upvotes_count),
        ];
    })->all();

    usort($scored, fn (array $first, array $second) => $second['score'] <=> $first['score']
        ?: $first['quiz']->id <=> $second['quiz']->id);

    $creatorCounts = [];
    $suggestionIds = [];

    foreach ($scored as $item) {
        $creatorId = $item['quiz']->user_id;
        $creatorCounts[$creatorId] = $creatorCounts[$creatorId] ?? 0;

        if ($creatorCounts[$creatorId] >= 3) {
            continue;
        }

        $suggestionIds[] = $item['quiz']->id;
        $creatorCounts[$creatorId]++;

        if (count($suggestionIds) >= 12) {
            break;
        }
    }

    return $suggestionIds;
}

beforeEach(function () {
    config([
        'quiz.suggestion_w_author' => 0,
        'quiz.suggestion_w_stats' => 1,
        'quiz.suggestion_w_votes' => 0,
    ]);
});

test('both low-play quizzes use the neutral statistics score', function () {
    $currentCreator = makeSuggestionScoringUser();
    $otherCreator = makeSuggestionScoringUser();
    $thirdCreator = makeSuggestionScoringUser();

    $current = makeSuggestionScoringQuiz($currentCreator, 9, 4);
    $highPlayCandidate = makeSuggestionScoringQuiz($otherCreator, 10, 0);
    $lowPlayCandidate = makeSuggestionScoringQuiz($thirdCreator, 8, 4);

    $suggestions = (new SuggestionService)->getSuggestions($current, null);

    expect($suggestions->pluck('id')->all())->toBe([
        $highPlayCandidate->id,
        $lowPlayCandidate->id,
    ]);
});

test('one low-play quiz uses the neutral statistics score', function () {
    $currentCreator = makeSuggestionScoringUser();
    $lowPlayCreator = makeSuggestionScoringUser();
    $highPlayCreator = makeSuggestionScoringUser();

    $current = makeSuggestionScoringQuiz($currentCreator, 10, 2);
    $lowPlayCandidate = makeSuggestionScoringQuiz($lowPlayCreator, 8, 4);
    $highPlayCandidate = makeSuggestionScoringQuiz($highPlayCreator, 10, 6);

    $suggestions = (new SuggestionService)->getSuggestions($current, null);

    expect($suggestions->pluck('id')->all())->toBe([
        $highPlayCandidate->id,
        $lowPlayCandidate->id,
    ]);
});

test('two adequately played quizzes use pass-rate similarity', function () {
    $currentCreator = makeSuggestionScoringUser();
    $similarCreator = makeSuggestionScoringUser();
    $dissimilarCreator = makeSuggestionScoringUser();

    $current = makeSuggestionScoringQuiz($currentCreator, 20, 10);
    $similarCandidate = makeSuggestionScoringQuiz($similarCreator, 10, 5);
    $dissimilarCandidate = makeSuggestionScoringQuiz($dissimilarCreator, 10, 0);

    $suggestions = (new SuggestionService)->getSuggestions($current, null);

    expect($suggestions->pluck('id')->all())->toBe([
        $similarCandidate->id,
        $dissimilarCandidate->id,
    ]);
});

test('nine runs use the neutral score while ten runs use pass-rate similarity', function () {
    $currentCreator = makeSuggestionScoringUser();
    $nineRunCreator = makeSuggestionScoringUser();
    $tenRunCreator = makeSuggestionScoringUser();

    $current = makeSuggestionScoringQuiz($currentCreator, 9, 4);
    $tenRunCandidate = makeSuggestionScoringQuiz($tenRunCreator, 10, 0);
    $nineRunCandidate = makeSuggestionScoringQuiz($nineRunCreator, 9, 4);

    $suggestions = (new SuggestionService)->getSuggestions($current, null);

    expect($suggestions->pluck('id')->all())->toBe([
        $tenRunCandidate->id,
        $nineRunCandidate->id,
    ]);
});

test('SQL suggestions match the PHP reference in one query across filters and score inputs', function () {
    config([
        'quiz.suggestion_w_author' => 3,
        'quiz.suggestion_w_stats' => 2,
        'quiz.suggestion_w_votes' => 1,
    ]);

    $currentCreator = makeSuggestionScoringUser();
    $otherCreator = makeSuggestionScoringUser();
    $viewer = makeSuggestionScoringUser();
    $current = makeSuggestionScoringQuiz($currentCreator, 20, 10);

    $candidateWithQuestion = makeSuggestionScoringQuiz($currentCreator, 9, 4, 1000);
    $candidateWithQuestion->questions()->create([
        'position' => 0,
        'prompt' => 'A sample prompt',
        'options' => ['A', 'B', 'C', 'D'],
        'correct_option_index' => 0,
    ]);
    makeSuggestionScoringQuiz($currentCreator, 10, 5, 10);
    makeSuggestionScoringQuiz($currentCreator, 20, 18, 50);
    makeSuggestionScoringQuiz($currentCreator, 30, 2, 100);
    makeSuggestionScoringQuiz($otherCreator, 10, 5, 5);
    makeSuggestionScoringQuiz($otherCreator, 9, 8, 100);

    $passedQuiz = makeSuggestionScoringQuiz($otherCreator, 20, 20, 500);
    makeSuggestionScoringQuiz($otherCreator, 20, 20, 400, status: 'draft');
    makeSuggestionScoringQuiz($otherCreator, 20, 20, 300, isListed: false);
    QuizUserStat::create([
        'user_id' => $viewer->id,
        'quiz_id' => $passedQuiz->id,
        'attempts' => 1,
        'best_reached' => 5,
        'passed' => true,
        'last_played_at' => now(),
    ]);

    $expectedIds = referenceSuggestionIds($current, $viewer->id);
    $connection = DB::connection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();

    $suggestions = (new SuggestionService)->getSuggestions($current, $viewer->id);
    $actualIds = $suggestions->pluck('id')->all();
    $queryCount = count($connection->getQueryLog());

    $connection->disableQueryLog();

    expect($actualIds)->toBe($expectedIds)
        ->and($queryCount)->toBe(1)
        ->and($suggestions->firstWhere('id', $candidateWithQuestion->id)->questions_count)->toBe(1)
        ->and($suggestions->firstWhere('id', $candidateWithQuestion->id)->user->name)->toBe($currentCreator->name);
});

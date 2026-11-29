<?php

use App\Models\Quiz;
use App\Models\User;
use App\Services\SuggestionService;
use Illuminate\Support\Str;

function makeSuggestionScoringUser(): User
{
    return User::create([
        'google_id' => 'score_'.Str::random(10),
        'name' => 'Scoring Creator',
        'email' => Str::random(10).'@score.example',
    ]);
}

function makeSuggestionScoringQuiz(User $creator, int $runs, int $passes): Quiz
{
    return Quiz::create([
        'ulid' => strtolower(Str::ulid()),
        'user_id' => $creator->id,
        'title' => 'Suggestion score test',
        'mode' => 'strict',
        'seconds_per_question' => 10,
        'status' => 'published',
        'is_listed' => true,
        'runs_count' => $runs,
        'passes_count' => $passes,
        'upvotes_count' => 0,
    ]);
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

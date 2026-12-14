<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Recognition;
use App\Models\Survey;
use App\Models\SurveyActionPlan;
use App\Models\SurveyResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EngagementController extends Controller
{
    public function overview(): JsonResponse
    {
        $surveys = Survey::with(['responses', 'actionPlans'])->orderByDesc('created_at')->get()->map(function ($s) {
            $count = $s->responses->count();
            $avg = $count > 0 ? round($s->responses->avg('overall_score'), 2) : 0;

            return [
                ...$s->only(['id', 'title_en', 'title_km', 'type', 'is_anonymous', 'questions', 'status', 'created_at']),
                'response_count' => $count,
                'average_score' => $avg,
                'sentiment_breakdown' => $s->responses->groupBy('sentiment')->map->count(),
                'action_plans' => $s->actionPlans,
            ];
        });

        return response()->json([
            'surveys' => $surveys,
            'recognitions' => Recognition::with(['fromUser:id,name', 'toEmployee:id,employee_code,first_name,last_name,khmer_name'])
                ->orderByDesc('created_at')->limit(50)->get(),
        ]);
    }

    public function storeSurvey(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title_en' => ['required', 'string', 'max:180'],
            'title_km' => ['nullable', 'string', 'max:180'],
            'type' => ['required', 'in:pulse,engagement'],
            'is_anonymous' => ['boolean'],
            'questions' => ['required', 'array', 'min:1'],
        ]);

        $survey = Survey::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $survey], 201);
    }

    public function submitResponse(Request $request, Survey $survey): JsonResponse
    {
        $validated = $request->validate([
            'overall_score' => ['required', 'integer', 'min:1', 'max:5'],
            'answers' => ['nullable', 'array'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $hash = $survey->is_anonymous
            ? hash('sha256', $survey->id.':'.$request->user()->id.':'.config('app.key'))
            : null;

        $comment = strtolower((string) ($validated['comment'] ?? ''));
        $sentiment = 'neutral';
        if ($validated['overall_score'] >= 4 || str_contains($comment, 'great') || str_contains($comment, 'good') || str_contains($comment, 'love')) {
            $sentiment = 'positive';
        } elseif ($validated['overall_score'] <= 2 || str_contains($comment, 'bad') || str_contains($comment, 'stress') || str_contains($comment, 'burnout')) {
            $sentiment = 'negative';
        }

        $resp = SurveyResponse::create([
            'survey_id' => $survey->id,
            'respondent_hash' => $hash,
            'overall_score' => $validated['overall_score'],
            'answers' => $validated['answers'] ?? [],
            'comment' => $validated['comment'] ?? null,
            'sentiment' => $sentiment,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $resp], 201);
    }

    public function storeRecognition(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to_employee_id' => ['required', 'integer', 'exists:employees,id'],
            'badge' => ['required', 'in:team_player,innovator,customer_hero,mentor'],
            'points' => ['nullable', 'integer', 'min:10', 'max:500'],
            'message' => ['required', 'string', 'max:500'],
        ]);

        $rec = Recognition::create([
            ...$validated,
            'from_user_id' => $request->user()->id,
            'points' => $validated['points'] ?? 50,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $rec->load(['fromUser:id,name', 'toEmployee:id,first_name,last_name'])], 201);
    }

    public function storeActionPlan(Request $request, Survey $survey): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'owner_name' => ['nullable', 'string', 'max:120'],
            'due_date' => ['nullable', 'date'],
        ]);

        $plan = SurveyActionPlan::create([...$validated, 'survey_id' => $survey->id]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $plan], 201);
    }
}

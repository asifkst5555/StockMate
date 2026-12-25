<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\StoreRecurringExpenseRequest;
use App\Http\Requests\UpdateRecurringExpenseRequest;
use App\Models\RecurringExpense;
use App\Models\RecurringExpenseOccurrence;
use App\Services\RecurringExpense\RecurringExpenseService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class RecurringExpenseAPIController extends AppBaseController
{
    public function __construct(private RecurringExpenseService $recurringExpenseService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'search' => 'nullable|string|max:120',
                'status' => 'nullable|in:active,paused,cancelled,completed',
                'frequency' => 'nullable|in:daily,weekly,monthly,yearly',
                'store_id' => 'nullable|integer|min:1',
                'warehouse_id' => 'nullable|string|max:32',
                'per_page' => 'nullable|integer|min:5|max:100',
                'page' => 'nullable|integer|min:1',
            ]);

            $result = $this->recurringExpenseService->listSchedules($request->user(), $validated);
            $paginator = $result['paginator'];

            return response()->json([
                'success' => true,
                'summary' => $result['summary'],
                'data' => collect($paginator->items())
                    ->map(fn (RecurringExpense $schedule) => $this->recurringExpenseService->serializeSchedule($schedule))
                    ->values()
                    ->all(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function options(Request $request): JsonResponse
    {
        try {
            return response()->json([
                'success' => true,
                'data' => $this->recurringExpenseService->getFormOptions($request->user()),
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function show(Request $request, int $id): JsonResponse
    {
        try {
            $detail = $this->recurringExpenseService->getScheduleDetail($request->user(), $id);

            return response()->json([
                'success' => true,
                'data' => $detail,
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Recurring expense schedule not found.'], 404);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function store(StoreRecurringExpenseRequest $request): JsonResponse
    {
        try {
            $schedule = $this->recurringExpenseService->createSchedule($request->user(), $request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Recurring expense schedule created successfully.',
                'data' => $this->recurringExpenseService->serializeSchedule($schedule),
            ], 201);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function update(UpdateRecurringExpenseRequest $request, int $id): JsonResponse
    {
        try {
            $schedule = $this->recurringExpenseService->updateSchedule($request->user(), $id, $request->validated());

            return response()->json([
                'success' => true,
                'message' => 'Recurring expense schedule updated for future occurrences.',
                'data' => $this->recurringExpenseService->serializeSchedule($schedule),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Recurring expense schedule not found.'], 404);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function pause(Request $request, int $id): JsonResponse
    {
        try {
            $schedule = $this->recurringExpenseService->pauseSchedule($request->user(), $id);

            return response()->json([
                'success' => true,
                'message' => 'Recurring expense schedule paused.',
                'data' => $this->recurringExpenseService->serializeSchedule($schedule),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Recurring expense schedule not found.'], 404);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function resume(Request $request, int $id): JsonResponse
    {
        try {
            $schedule = $this->recurringExpenseService->resumeSchedule($request->user(), $id);

            return response()->json([
                'success' => true,
                'message' => 'Recurring expense schedule resumed.',
                'data' => $this->recurringExpenseService->serializeSchedule($schedule),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Recurring expense schedule not found.'], 404);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        try {
            $schedule = $this->recurringExpenseService->cancelSchedule($request->user(), $id);

            return response()->json([
                'success' => true,
                'message' => 'Recurring expense schedule cancelled. Previously generated expenses were preserved.',
                'data' => $this->recurringExpenseService->serializeSchedule($schedule),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Recurring expense schedule not found.'], 404);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function history(Request $request): JsonResponse
    {
        try {
            $validated = $request->validate([
                'recurring_expense_id' => 'nullable|integer|min:1',
                'status' => 'nullable|in:pending,processing,generated,failed,skipped',
                'start_date' => 'nullable|date_format:Y-m-d',
                'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
                'store_id' => 'nullable|integer|min:1',
                'search' => 'nullable|string|max:120',
                'per_page' => 'nullable|integer|min:5|max:100',
                'page' => 'nullable|integer|min:1',
            ]);

            $paginator = $this->recurringExpenseService->listHistory($request->user(), $validated);

            return response()->json([
                'success' => true,
                'data' => collect($paginator->items())
                    ->map(fn (RecurringExpenseOccurrence $occ) => $this->recurringExpenseService->serializeOccurrence($occ))
                    ->values()
                    ->all(),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
    }

    public function failures(Request $request): JsonResponse
    {
        $request->merge(['status' => RecurringExpenseOccurrence::STATUS_FAILED]);

        return $this->history($request);
    }

    public function retryOccurrence(Request $request, int $id): JsonResponse
    {
        try {
            $outcome = $this->recurringExpenseService->retryOccurrence($request->user(), $id);
            $statusCode = $outcome['status'] === 'failed' ? 422 : 200;

            return response()->json([
                'success' => $outcome['status'] !== 'failed',
                'status' => $outcome['status'],
                'message' => $outcome['message'],
                'data' => $outcome['occurrence']
                    ? $this->recurringExpenseService->serializeOccurrence($outcome['occurrence'])
                    : null,
            ], $statusCode);
        } catch (ModelNotFoundException) {
            return response()->json(['success' => false, 'message' => 'Occurrence record not found.'], 404);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            throw $e;
        }
    }
}

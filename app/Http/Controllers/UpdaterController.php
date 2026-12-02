<?php

namespace App\Http\Controllers;

use App\Models\UpdaterRun;
use App\Services\UpdaterRunService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class UpdaterController extends Controller
{
    public function index(): View
    {
        return view('update');
    }

    public function versions(UpdaterRunService $updater): JsonResponse
    {
        try {
            return response()->json($updater->versions());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'error' => 'Could not check for updates: ' . $exception->getMessage(),
            ], 503);
        }
    }

    public function status(UpdaterRunService $updater): JsonResponse
    {
        $run = $updater->currentRun();

        return response()->json(['run' => $run ? $this->runPayload($run) : null]);
    }

    public function start(UpdaterRunService $updater): JsonResponse
    {
        try {
            return response()->json(['run' => $this->runPayload($updater->start())], 202);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['error' => $exception->getMessage()], 422);
        }
    }

    public function work(UpdaterRunService $updater): JsonResponse
    {
        $run = $updater->workNext();

        return response()->json(['run' => $run ? $this->runPayload($run) : null]);
    }

    public function nudge(UpdaterRunService $updater): Response
    {
        $updater->nudgeWorker();

        return response()->noContent();
    }

    public function checkAutomatically(UpdaterRunService $updater): Response
    {
        $updater->checkAndStartAutomatically();

        return response()->noContent();
    }

    private function runPayload(UpdaterRun $run): array
    {
        return [
            'id' => $run->id,
            'targetVersion' => $run->target_version,
            'installedVersion' => $run->installed_version,
            'status' => $run->status,
            'stage' => $run->stage,
            'progress' => $run->progress,
            'message' => $run->message,
            'error' => $run->error,
            'completedStages' => $run->completed_stages ?? [],
            'finishedAt' => $run->finished_at?->toIso8601String(),
        ];
    }
}

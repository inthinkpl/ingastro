<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Services\VpsHealthService;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;

class CentralHealthController extends Controller
{
    public function index(VpsHealthService $healthService)
    {
        return Inertia::render('Central/SystemHealth', [
            'diagnostics' => $healthService->getFullDiagnostics(),
        ]);
    }

    public function retryAllFailed()
    {
        Artisan::call('queue:retry', ['id' => ['all']]);

        return back()->with('success', 'Ponowiono wszystkie nieudane zadania w kolejce (queue:retry all).');
    }

    public function flushFailed()
    {
        Artisan::call('queue:flush');

        return back()->with('success', 'Wyczyszczono historię nieudanych zadań (queue:flush).');
    }
}
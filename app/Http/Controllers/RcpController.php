<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WorkShift;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RcpController extends Controller
{
    /**
     * Widok panelu ewidencji czasu pracy (RCP).
     */
    public function index(Request $request)
    {
        $activeShifts = WorkShift::with('user')
            ->whereIn('status', ['working', 'on_break'])
            ->orderBy('clock_in', 'asc')
            ->get();

        $query = WorkShift::with('user')->whereNotNull('clock_out');

        if ($request->filled('user_id') && $request->user_id !== 'all') {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('clock_in', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('clock_in', '<=', $request->date_to);
        }

        $historyShifts = $query->latest('clock_in')->paginate(15)->withQueryString();

        $users = User::select('id', 'name', 'role')->orderBy('name')->get();

        // Statystyki dzisiejsze (uwzględniają zapisane przerwy oraz trwającą przerwę)
        $now = Carbon::now();
        $todayShifts = WorkShift::with('user')->whereDate('clock_in', Carbon::today())->get();

        $totalMinutesToday = 0;
        $laborCostToday = 0.0;

        foreach ($todayShifts as $shift) {
            $end = $shift->clock_out ?? $now;
            $activeBreakMinutes = ($shift->status === 'on_break' && $shift->break_start_at)
                ? (int) round($shift->break_start_at->diffInSeconds($now) / 60)
                : 0;

            $totalBreak = (int) ($shift->break_minutes ?? 0) + $activeBreakMinutes;
            $netMinutes = max(0, $shift->clock_in->diffInMinutes($end) - $totalBreak);

            $totalMinutesToday += $netMinutes;

            $rate = (float) ($shift->hourly_rate ?: $shift->user?->hourly_rate ?: 0);
            $laborCostToday += ($netMinutes / 60) * $rate;
        }

        return Inertia::render('Admin/WorkTime/Index', [
            'activeShifts'  => $activeShifts,
            'historyShifts' => $historyShifts,
            'users'         => $users,
            'filters'       => $request->only(['user_id', 'date_from', 'date_to']),
            'stats'         => [
                'total_hours_today' => round($totalMinutesToday / 60, 1),
                'labor_cost_today'  => round($laborCostToday, 2),
            ],
        ]);
    }

    /**
     * Rozpoczęcie zmiany roboczej (Clock In).
     */
    public function clockIn(Request $request)
    {
        $user = $request->user();

        $existing = WorkShift::where('user_id', $user->id)
            ->whereIn('status', ['working', 'on_break'])
            ->first();

        if ($existing) {
            return back()->with('error', 'Masz już rozpoczętą zmianę!');
        }

        WorkShift::create([
            'user_id'     => $user->id,
            'clock_in'    => Carbon::now(),
            'status'      => 'working',
            'hourly_rate' => $user->hourly_rate ?? 0,
        ]);

        return back()->with('success', 'Rozpoczęto zmianę roboczą.');
    }

    /**
     * Przełączenie przerwy (Pauza / Wznowienie).
     */
    public function togglePause(Request $request)
    {
        $shift = WorkShift::where('user_id', $request->user()->id)
            ->whereIn('status', ['working', 'on_break'])
            ->first();

        if (!$shift) {
            return back()->with('error', 'Nie masz obecnie aktywnej zmiany.');
        }

        if ($shift->status === 'working') {
            $shift->update([
                'status'         => 'on_break',
                'break_start_at' => Carbon::now(),
            ]);

            return back()->with('success', 'Rozpoczęto przerwę.');
        }

        $breakAdd = $shift->break_start_at
            ? (int) round($shift->break_start_at->diffInSeconds(Carbon::now()) / 60)
            : 0;

        $shift->update([
            'status'         => 'working',
            'break_minutes'  => (int) ($shift->break_minutes ?? 0) + $breakAdd,
            'break_start_at' => null,
        ]);

        return back()->with('success', 'Wznowiono pracę po przerwie.');
    }

    /**
     * Zakończenie zmiany roboczej (Clock Out).
     */
    public function clockOut(Request $request)
    {
        $shift = WorkShift::where('user_id', $request->user()->id)
            ->whereIn('status', ['working', 'on_break'])
            ->first();

        if (!$shift) {
            return back()->with('error', 'Nie masz obecnie aktywnej zmiany do zakończenia.');
        }

        $breakMinutes = (int) ($shift->break_minutes ?? 0);

        if ($shift->status === 'on_break' && $shift->break_start_at) {
            $breakMinutes += (int) round($shift->break_start_at->diffInSeconds(Carbon::now()) / 60);
        }

        $shift->update([
            'clock_out'      => Carbon::now(),
            'status'         => 'completed',
            'break_minutes'  => $breakMinutes,
            'break_start_at' => null,
        ]);

        return back()->with('success', 'Zakończono zmianę roboczą.');
    }

    /**
     * Ręczne dodanie wpisu RCP przez administratora/menedżera.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id'       => 'required|exists:users,id',
            'clock_in'      => 'required|date',
            'clock_out'     => 'nullable|date|after_or_equal:clock_in',
            'break_minutes' => 'nullable|integer|min:0',
            'notes'         => 'nullable|string|max:500',
        ]);

        if (empty($validated['clock_out'])) {
            $hasOpenShift = WorkShift::where('user_id', $validated['user_id'])
                ->whereIn('status', ['working', 'on_break'])
                ->exists();

            if ($hasOpenShift) {
                return back()->withErrors([
                    'user_id' => 'Ten pracownik ma już otwartą aktywną zmianę. Podaj godzinę zakończenia lub zamknij najpierw obecną zmianę.',
                ]);
            }
        }

        $employee = User::find($validated['user_id']);

        WorkShift::create([
            'user_id'       => $validated['user_id'],
            'clock_in'      => Carbon::parse($validated['clock_in']),
            'clock_out'     => !empty($validated['clock_out']) ? Carbon::parse($validated['clock_out']) : null,
            'break_minutes' => (int) ($validated['break_minutes'] ?? 0),
            'notes'         => $validated['notes'] ?? null,
            'status'        => !empty($validated['clock_out']) ? 'completed' : 'working',
            'hourly_rate'   => $employee?->hourly_rate ?? 0,
        ]);

        return back()->with('success', 'Wpis czasu pracy został utworzony.');
    }

    /**
     * Korekta istniejącego wpisu RCP przez administratora/menedżera.
     */
    public function update(Request $request, WorkShift $shift)
    {
        $validated = $request->validate([
            'user_id'       => 'required|exists:users,id',
            'clock_in'      => 'required|date',
            'clock_out'     => 'nullable|date|after_or_equal:clock_in',
            'break_minutes' => 'nullable|integer|min:0',
            'notes'         => 'nullable|string|max:500',
        ]);

        if (empty($validated['clock_out'])) {
            $hasOtherOpenShift = WorkShift::where('user_id', $validated['user_id'])
                ->where('id', '!=', $shift->id)
                ->whereIn('status', ['working', 'on_break'])
                ->exists();

            if ($hasOtherOpenShift) {
                return back()->withErrors([
                    'user_id' => 'Ten pracownik ma już inną otwartą zmianę.',
                ]);
            }
        }

        $shift->update([
            'user_id'        => $validated['user_id'],
            'clock_in'       => Carbon::parse($validated['clock_in']),
            'clock_out'      => !empty($validated['clock_out']) ? Carbon::parse($validated['clock_out']) : null,
            'break_minutes'  => (int) ($validated['break_minutes'] ?? 0),
            'notes'          => $validated['notes'] ?? null,
            'status'         => !empty($validated['clock_out']) ? 'corrected' : 'working',
            'break_start_at' => null,
        ]);

        return back()->with('success', 'Zaktualizowano wpis ewidencji.');
    }

    /**
     * Eksport historii ewidencji czasu pracy do pliku CSV (UTF-8 z BOM dla Excela).
     */
    public function export(Request $request)
    {
        $query = WorkShift::with('user')->whereNotNull('clock_out');

        if ($request->filled('user_id') && $request->user_id !== 'all') {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('date_from')) {
            $query->whereDate('clock_in', '>=', $request->date_from);
        }

        if ($request->filled('date_to')) {
            $query->whereDate('clock_in', '<=', $request->date_to);
        }

        $shifts = $query->latest('clock_in')->get();

        $filename = 'ewidencja_rcp_' . now()->format('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($shifts) {
            $handle = fopen('php://output', 'w');
            // BOM UTF-8 dla poprawnego wyświetlania polskich znaków w MS Excel
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, [
                'ID',
                'Pracownik',
                'Stanowisko',
                'Rozpoczecie',
                'Zakonczenie',
                'Przerwa (min)',
                'Czas netto (h)',
                'Stawka (zl/h)',
                'Kwota (zl)',
                'Status',
                'Uwagi',
            ], ';');

            foreach ($shifts as $shift) {
                $netMinutes = max(0, $shift->clock_in->diffInMinutes($shift->clock_out) - (int) ($shift->break_minutes ?? 0));
                $hours = round($netMinutes / 60, 2);
                $rate = (float) ($shift->hourly_rate ?: $shift->user?->hourly_rate ?: 0);
                $cost = round($hours * $rate, 2);

                fputcsv($handle, [
                    $shift->id,
                    $shift->user?->name ?? 'Usunięty pracownik',
                    $shift->user?->role ?? '-',
                    $shift->clock_in->format('Y-m-d H:i'),
                    $shift->clock_out->format('Y-m-d H:i'),
                    (int) ($shift->break_minutes ?? 0),
                    number_format($hours, 2, ',', ''),
                    number_format($rate, 2, ',', ''),
                    number_format($cost, 2, ',', ''),
                    $shift->status,
                    $shift->notes ?? '',
                ], ';');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
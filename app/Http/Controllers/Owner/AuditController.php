<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $logs = ActivityLog::with('user')
            ->when($q = trim((string) $request->query('q')), fn ($query) => $query->where(fn ($w) => $w
                ->where('description', 'like', "%{$q}%")
                ->orWhere('ip_address', 'like', "%{$q}%")))
            ->when($request->filled('action'), fn ($query) => $query->where('action', $request->query('action')))
            ->when($request->filled('user'), fn ($query) => $query->where('user_id', (int) $request->query('user')))
            ->when($request->filled('from'), fn ($query) => $query->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($query) => $query->whereDate('created_at', '<=', $request->query('to')))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $summary = [
            'total' => ActivityLog::count(),
            'today' => ActivityLog::whereDate('created_at', today())->count(),
            'payments' => ActivityLog::where('action', 'payment_recorded')->count(),
            'conflicts' => ActivityLog::where('action', 'booking_conflict_blocked')->count(),
        ];

        return view('owner.audit', [
            'logs' => $logs,
            'summary' => $summary,
            'actions' => ActivityLog::ACTION_LABELS,
            'users' => User::orderBy('name')->get(),
        ]);
    }
}

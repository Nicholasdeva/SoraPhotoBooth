<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\PhotoboothSession;
use App\Models\StripTemplate;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $staff = $request->user();

        return view('dashboard.staff.index', [
            'stats' => [
                'sessions' => PhotoboothSession::query()
                    ->where('operator_id', $staff->id)
                    ->count(),
                'templates' => StripTemplate::query()->where('is_active', true)->count(),
            ],
            'recentSessions' => PhotoboothSession::query()
                ->with('templateVersion:id,template_id,version_number,name_snapshot')
                ->where('operator_id', $staff->id)
                ->latest()
                ->limit(6)
                ->get(),
        ]);
    }
}

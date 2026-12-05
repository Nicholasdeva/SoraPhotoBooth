<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PhotoboothSession;
use App\Models\StripCategory;
use App\Models\StripTemplate;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('dashboard.admin.index', [
            'stats' => [
                'sessions' => PhotoboothSession::query()->count(),
                'templates' => StripTemplate::query()->count(),
                'categories' => StripCategory::query()->count(),
                'staff' => User::query()->where('role', User::ROLE_STAFF)->count(),
            ],
            'recentSessions' => PhotoboothSession::query()
                ->with([
                    'templateVersion:id,template_id,version_number,name_snapshot',
                    'operator:id,name',
                ])
                ->latest()
                ->limit(6)
                ->get(),
        ]);
    }
}

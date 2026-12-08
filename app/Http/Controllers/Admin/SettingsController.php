<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $settings = [
            'Application Name' => config('app.name'),
            'Environment' => config('app.env'),
            'Timezone' => config('app.timezone'),
            'Locale' => config('app.locale'),
            'Session Lifetime' => config('session.lifetime').' minutes',
            'Secure Session Cookie' => config('session.secure') ? 'Enabled' : 'Disabled',
        ];

        return view('admin.settings.index', compact('settings'));
    }
}

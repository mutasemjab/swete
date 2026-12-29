<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\ModuleController;
use App\Models\OrderResponsible;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Models\User;
use Illuminate\Http\Request;

class PurchaseRequestReminderRecipientController extends ModuleController
{
    protected string $module = 'settings';

    public function index()
    {
        $users              = User::where('status', true)->orderBy('name')->get();
        $responsibles = OrderResponsible::pluck('user_id', 'channel');

        return $this->moduleView('settings.purchase-request-reminder-recipients.index', compact('users', 'responsibles'));
    }

    public function update(Request $request)
    {
        $active = Rule::exists('users', 'id')->where('status', true);
        $validated = $request->validate([
            'internal' => ['required', 'integer', 'different:external', $active],
            'external' => ['required', 'integer', 'different:internal', $active],
        ]);

        DB::transaction(function () use ($validated) {
            foreach (['internal', 'external'] as $channel) {
                OrderResponsible::updateOrCreate(['channel' => $channel], ['user_id' => $validated[$channel]]);
            }
        });

        return redirect()->route('settings.purchase-request-reminder-recipients.index')
            ->with('success', __('settings.purchase_request_reminder_recipients_saved'));
    }
}

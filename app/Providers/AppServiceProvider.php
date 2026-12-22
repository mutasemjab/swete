<?php

namespace App\Providers;

use App\Models\Appointment;
use App\Models\Approval;
use App\Models\MaintenanceContractPayment;
use App\Models\MaintenanceReportMaterialApproval;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceVisit;
use App\Models\PriceQuote;
use App\Models\PurchaseRequestApproval;
use App\Models\PurchaseRequestReminder;
use App\Models\PurchaseRequestReminderRecipient;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        View::composer('layouts.app', function ($view) {
            $count = 0;
            $view->with('inboxUnreadCount', Auth::check() && \App\Support\MaintenanceFeatures::ready()
                ? \App\Models\MaintenanceNotification::where('user_id', Auth::id())->whereNull('read_at')->count()
                : 0);

            $view->with('appointmentsDueCount', Auth::check()
                ? Appointment::assignedTo(Auth::id())->due()->count()
                : 0);

            $view->with('quotesToInvoiceCount', Auth::check()
                ? PriceQuote::assignedTo(Auth::id())->pendingInvoice()->count()
                : 0);

            $view->with('contractPaymentsToInvoiceCount', Auth::check()
                ? MaintenanceContractPayment::assignedTo(Auth::id())->pendingInvoice()->count()
                : 0);

            if (Auth::check()) {
                $count = Approval::where('approver_id', Auth::id())->where('status', 'pending')->count()
                    + PurchaseRequestApproval::where('user_id', Auth::id())->where('decision', 'pending')->count()
                    + MaintenanceReportMaterialApproval::where('user_id', Auth::id())->where('decision', 'pending')->count();

                if (PurchaseRequestReminderRecipient::where('user_id', Auth::id())->exists()) {
                    $count += PurchaseRequestReminder::where('status', 'pending')->count();
                }

                if (Auth::user()->is_maintenance_manager) {
                    $count += MaintenanceRequest::where('status', 'pending')->count()
                        + MaintenanceVisit::where('status', 'customer_signed')->count();
                }
            }

            $view->with('pendingApprovalsCount', $count);
        });
    }
}

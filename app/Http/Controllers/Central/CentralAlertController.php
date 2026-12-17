<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\AlertRecipient;
use App\Models\SuperAdminAuditLog;
use App\Services\OperationalAlertService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CentralAlertController extends Controller
{
    public function store(Request $request)
    {
        $allowedEvents = array_keys(AlertRecipient::EVENT_TYPES);

        $validated = $request->validate([
            'name'                => ['required', 'string', 'max:120'],
            'email'               => ['required', 'email', 'max:190', Rule::unique('mysql.alert_recipients', 'email')],
            'subscribed_events'   => ['required', 'array', 'min:1'],
            'subscribed_events.*' => ['string', Rule::in($allowedEvents)],
        ]);

        $recipient = AlertRecipient::on('mysql')->create([
            'name'              => $validated['name'],
            'email'             => $validated['email'],
            'subscribed_events' => array_values(array_unique($validated['subscribed_events'])),
            'is_active'         => true,
        ]);

        SuperAdminAuditLog::record(
            'alerts.recipient_created',
            "Dodano odbiorcę alertów HQ: {$recipient->email}",
            'alert_recipient',
            (string) $recipient->id,
            ['events' => $recipient->subscribed_events]
        );

        return redirect()->back()->with('success', "Dodano odbiorcę alertów: {$recipient->email}.");
    }

    public function update(Request $request, $id)
    {
        $recipient = AlertRecipient::on('mysql')->findOrFail($id);
        $allowedEvents = array_keys(AlertRecipient::EVENT_TYPES);

        $validated = $request->validate([
            'name'                => ['required', 'string', 'max:120'],
            'subscribed_events'   => ['required', 'array', 'min:1'],
            'subscribed_events.*' => ['string', Rule::in($allowedEvents)],
            'is_active'           => ['required', 'boolean'],
        ]);

        $recipient->update([
            'name'              => $validated['name'],
            'subscribed_events' => array_values(array_unique($validated['subscribed_events'])),
            'is_active'         => $validated['is_active'],
        ]);

        SuperAdminAuditLog::record(
            'alerts.recipient_updated',
            "Zaktualizowano subskrypcje alertów dla {$recipient->email}",
            'alert_recipient',
            (string) $recipient->id,
            ['events' => $recipient->subscribed_events, 'is_active' => $recipient->is_active]
        );

        return redirect()->back()->with('success', "Zapisano ustawienia alertów dla {$recipient->email}.");
    }

    public function destroy($id)
    {
        $recipient = AlertRecipient::on('mysql')->findOrFail($id);
        $email = $recipient->email;
        $recipient->delete();

        SuperAdminAuditLog::record(
            'alerts.recipient_deleted',
            "Usunięto odbiorcę alertów HQ: {$email}",
            'alert_recipient',
            (string) $id
        );

        return redirect()->back()->with('success', "Usunięto odbiorcę {$email}.");
    }

    public function test($id)
    {
        $recipient = AlertRecipient::on('mysql')->findOrFail($id);
        $sent = OperationalAlertService::sendTestAlert($recipient);

        if (! $sent) {
            return redirect()->back()->with('error', "Nie udało się wysłać alertu testowego na {$recipient->email}. Sprawdź konfigurację SMTP.");
        }

        return redirect()->back()->with('success', "Wysłano testowy alert na adres {$recipient->email}.");
    }

    public function runNow()
    {
        $result = OperationalAlertService::evaluateAndNotify();

        SuperAdminAuditLog::record(
            'alerts.check_manual',
            "Ręcznie uruchomiono skan alertów HQ: {$result['message']}",
            'system',
            'alerts:check-operational'
        );

        return redirect()->back()->with('success', $result['message']);
    }
}
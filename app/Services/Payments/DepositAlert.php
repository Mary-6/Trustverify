<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;
use App\Notifications\DepositReceivedNotification;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** Emails the business every time a deposit is credited; a mail failure never affects the credit. */
class DepositAlert
{
    public function __construct(private SettingsService $settings) {}

    public function recipients(): array
    {
        $configured = collect(preg_split('/[\s,;]+/', (string) $this->settings->get('notifications.deposit_alert_emails', '')))
            ->filter(fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL));

        $emails = $configured->isNotEmpty()
            ? $configured
            : User::whereIn('role', [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN])->whereNotNull('email')->pluck('email');

        return $emails->map(fn ($email) => strtolower(trim($email)))->unique()->values()->all();
    }

    public function send(Payment $payment): void
    {
        $recipients = $this->recipients();
        if ($recipients === []) {
            return;
        }

        try {
            Notification::route('mail', $recipients)->notifyNow(new DepositReceivedNotification($payment->loadMissing('user')));
        } catch (Throwable $e) {
            Log::warning('Deposit alert email failed', ['payment_id' => $payment->id, 'error' => $e->getMessage()]);
        }
    }
}

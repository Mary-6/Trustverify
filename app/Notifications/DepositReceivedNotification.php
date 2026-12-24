<?php

namespace App\Notifications;

use App\Models\Payment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DepositReceivedNotification extends Notification
{
    public function __construct(public Payment $payment) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payment = $this->payment;
        $user = $payment->user;
        $currency = $payment->currency ?: 'XAF';
        $money = fn ($amount) => number_format((float) $amount, 0, '.', ',').' '.$currency;

        $mail = (new MailMessage)
            ->subject('New deposit: '.$money($payment->amount).' from '.($user?->name ?? 'a customer'))
            ->greeting('New deposit received')
            ->line('A customer wallet was credited after Fapshi confirmed the payment.')
            ->line('Customer: '.($user?->name ?? 'Unknown').($user?->email ? ' ('.$user->email.')' : ''))
            ->line('Wallet credited: '.$money($payment->amount));

        if ((float) $payment->fee > 0) {
            $mail->line('Fee: '.$money($payment->fee))->line('Total paid: '.$money($payment->totalPaid()));
        }

        return $mail
            ->line('Method: '.($payment->method ? str_replace('_', ' ', ucfirst((string) $payment->method)) : 'Fapshi'))
            ->line('Reference: '.$payment->reference)
            ->line('Confirmed: '.optional($payment->verified_at ?? now())->format('d M Y, H:i'))
            ->action('View payments', route('admin.payments.index'));
    }
}

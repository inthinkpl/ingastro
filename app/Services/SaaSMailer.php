<?php

namespace App\Services;

use App\Mail\DynamicSaaSMail;
use App\Models\EmailTemplate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SaaSMailer
{
    /**
     * @param string $eventKey - klucz maila (np. 'welcome_tenant')
     * @param string $toEmail - adres odbiorcy
     * @param array $variables - tablica asocjacyjna, np. ['admin_name' => 'Jan']
     * @param array $attachments - tablica ścieżek bezwzględnych do załączników (np. faktur PDF)
     * @param bool $immediate - true wysyła od razu (bez kolejki), false przez kolejkę
     */
    public static function send(
        string $eventKey,
        string $toEmail,
        array $variables = [],
        array $attachments = [],
        bool $immediate = false
    ): bool {
        $template = EmailTemplate::on('mysql')->where('event_key', $eventKey)->first();

        if (!$template || !$template->is_active) {
            Log::warning("SaaSMailer: Szablon [{$eventKey}] nie istnieje lub jest nieaktywny.");
            return false;
        }

        $subject = $template->subject;
        $body = $template->body;

        foreach ($variables as $key => $value) {
            $search = '{' . $key . '}';
            $subject = str_replace($search, (string) $value, $subject);
            $body = str_replace($search, (string) $value, $body);
        }

        try {
            $mail = Mail::to($toEmail);
            $mailable = new DynamicSaaSMail($subject, $body, $attachments);

            if ($immediate || config('queue.default') === 'sync') {
                $mail->send($mailable);
            } else {
                $mail->queue($mailable);
            }

            return true;
        } catch (\Throwable $e) {
            Log::error("Błąd wysyłki SaaS Email [{$eventKey}] na {$toEmail}: " . $e->getMessage());
            return false;
        }
    }
}
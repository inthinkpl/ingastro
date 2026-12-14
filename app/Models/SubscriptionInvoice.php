<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionInvoice extends Model
{
    /**
     * Wymuszenie połączenia z bazą centralną dla modeli faktur subskrypcyjnych.
     */
    protected $connection = 'mysql';

    public const KSEF_STATUS_NOT_SENT = 'not_sent';
    public const KSEF_STATUS_PENDING  = 'pending';
    public const KSEF_STATUS_ACCEPTED = 'accepted';
    public const KSEF_STATUS_ERROR    = 'error';

    protected $fillable = [
        'tenant_id',
        'company_name',
        'nip',
        'number',
        'plan_name',
        'amount_net',
        'amount_vat',
        'amount_gross',
        'status',
        'pdf_path',
        'paid_at',
        'issued_at',
        'ksef_status',
        'ksef_reference_number',
        'ksef_session_reference',
        'ksef_xml_path',
        'ksef_upo_path',
        'ksef_sent_at',
        'ksef_upo_received_at',
        'ksef_error',
    ];

    protected $casts = [
        'paid_at'              => 'datetime',
        'issued_at'            => 'datetime',
        'ksef_sent_at'         => 'datetime',
        'ksef_upo_received_at' => 'datetime',
        'amount_net'           => 'float',
        'amount_vat'           => 'float',
        'amount_gross'         => 'float',
    ];

    /**
     * Relacja do Tenanta w bazie centralnej.
     */
    public function tenant()
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /**
     * Zwraca wyliczoną kwotę podatku VAT.
     */
    public function getCalculatedVatAttribute(): float
    {
        if ($this->amount_vat > 0) {
            return round((float) $this->amount_vat, 2);
        }

        return round((float) $this->amount_gross - (float) $this->amount_net, 2);
    }

    /**
     * Czy faktura została już przyjęta przez KSeF i posiada nadany numer referencyjny.
     */
    public function isKsefAccepted(): bool
    {
        return $this->ksef_status === self::KSEF_STATUS_ACCEPTED
            && !empty($this->ksef_reference_number);
    }

    /**
     * Czy fakturę można wysłać lub ponowić jej wysyłkę do KSeF.
     */
    public function canSendToKsef(): bool
    {
        if ($this->isKsefAccepted()) {
            return false;
        }

        $buyerNip = preg_replace('/\D+/', '', (string) ($this->nip ?? $this->tenant?->nip ?? ''));

        return strlen($buyerNip) === 10;
    }

    /**
     * Czytelna etykieta statusu KSeF dla panelu HQ.
     */
    public function getKsefStatusLabel(): string
    {
        return match ($this->ksef_status) {
            self::KSEF_STATUS_ACCEPTED => 'Przyjęta w KSeF',
            self::KSEF_STATUS_PENDING  => 'Przetwarzana w KSeF',
            self::KSEF_STATUS_ERROR    => 'Błąd wysyłki KSeF',
            default                    => 'Niewysłana',
        };
    }
}
<?php

namespace App\Concerns;

trait HasWhatsapp
{
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->phone);

        if (! $this->whatsapp || $digits === null || strlen($digits) < 10) {
            return null;
        }

        return 'https://wa.me/'.(strlen($digits) <= 11 ? '55' : '').$digits;
    }
}

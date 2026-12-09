<?php

namespace App\Services\Mail;

use App\Models\SandboxEmail;
use App\Models\User;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;

/** Simulasi email: surat disimpan di basis data (bisa dibaca pemilik), tidak ada yang dikirim keluar. */
class SandboxTransport extends AbstractTransport
{
    protected function doSend(SentMessage $message): void
    {
        $email = $message->getOriginalMessage();
        if (! $email instanceof Email) {
            return;
        }
        foreach ($email->getTo() as $to) {
            $row = new SandboxEmail([
                'to' => $to->getAddress(),
                'subject' => mb_substr((string) $email->getSubject(), 0, 250),
                'body' => trim(strip_tags((string) ($email->getTextBody() ?: $email->getHtmlBody()))),
            ]);
            $row->organization_id = User::withoutGlobalScopes()->where('email', $to->getAddress())->value('organization_id');
            $row->save();
        }
    }

    public function __toString(): string
    {
        return 'sandbox://';
    }
}

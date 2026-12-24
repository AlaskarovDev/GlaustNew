<?php

namespace App\Support\Mail;

use App\Mail\DocumentMail;
use App\Models\MailAccount;
use App\Models\MailLog;
use App\Models\SalesDocument;
use App\Models\User;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;

/**
 * «E-poçtla göndər»: a buyer document goes from the user's own connected mailbox (its SMTP server, the same login),
 * with a letter written for it in Azerbaijani, Russian or English and the document's PDF attached.
 */
class DocumentMailer
{
    public const LANGUAGES = ['az' => 'AZ', 'ru' => 'RU', 'en' => 'EN'];

    private const TITLES = [
        'az' => ['proforma' => 'Proforma faktura', 'specification' => 'Spesifikasiya', 'commercial' => 'Commercial Invoice', 'packing' => 'Packing List (qablaşdırma siyahısı)'],
        'ru' => ['proforma' => 'Проформа-инвойс', 'specification' => 'Спецификация', 'commercial' => 'Коммерческий инвойс (Commercial Invoice)', 'packing' => 'Упаковочный лист (Packing List)'],
        'en' => ['proforma' => 'Proforma Invoice', 'specification' => 'Specification', 'commercial' => 'Commercial Invoice', 'packing' => 'Packing List'],
    ];

    /** The PDF's file name, as «PDF yüklə» gives it. */
    public static function fileName(SalesDocument $doc): string
    {
        return ['proforma' => 'Proforma ', 'specification' => 'Specification ', 'commercial' => 'Commercial Invoice ', 'packing' => 'Packing List '][$doc->kind]
            .\Illuminate\Support\Str::slug($doc->number).'.pdf';
    }

    /** The buyer's addresses: the company's own first, then its contacts'. @return string[] */
    public static function recipients(SalesDocument $doc): array
    {
        $cp = $doc->counterparty;
        if (! $cp) {
            return [];
        }

        return collect([$cp->email])->merge($cp->contacts()->pluck('email'))->map(fn ($e) => mb_strtolower(trim((string) $e)))
            ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values()->all();
    }

    /** The letter's language: Russian for a specification or a buyer in Russia and its neighbours, Azerbaijani at home, else English. */
    public static function language(SalesDocument $doc): string
    {
        $country = mb_strtolower((string) $doc->counterparty?->country);
        if ($doc->kind === 'specification' || preg_match('/rus|росс|belar|белар|qazax|kazak|казах|özbək|uzbek|узбек|qırğız|kyrgyz|кирг|tacik|tajik|тадж|armen|ерм|арм|ermən|gürcü|georg|груз|moldov|молд|ukrain|укра/u', $country)) {
            return 'ru';
        }

        return preg_match('/azərb|azerb|азерб/u', $country) ? 'az' : 'en';
    }

    /** @return array<string, array{subject: string, body: string}> the letter in each language */
    public static function drafts(SalesDocument $doc, User $user): array
    {
        $company = tenant()?->name ?? '';
        $date = $doc->doc_date?->format('d.m.Y') ?? '';
        $amount = $doc->isPacking() ? null : money($doc->grandTotal(), $doc->currency);
        $contract = $doc->deal?->saleContract?->number;
        $out = [];
        foreach (array_keys(self::LANGUAGES) as $l) {
            $t = self::TITLES[$l][$doc->kind];
            $out[$l] = match ($l) {
                'az' => ['subject' => $t.' № '.$doc->number.' — '.$company,
                    'body' => "Salam,\n\n".$t.' № '.$doc->number.' ('.$date.')'.($amount ? ', məbləğ: '.$amount : '').($contract ? ', müqavilə № '.$contract : '')." əlavədə PDF formatında göndərilir.\n\nZəhmət olmasa, alındığını təsdiq edin.\n\nHörmətlə,\n"],
                'ru' => ['subject' => $t.' № '.$doc->number.' — '.$company,
                    'body' => "Добрый день!\n\nНаправляем вам ".$t.' № '.$doc->number.' от '.$date.($amount ? ' на сумму '.$amount : '').($contract ? ' по договору № '.$contract : '').". Документ во вложении (PDF).\n\nПросим подтвердить получение.\n\nС уважением,\n"],
                default => ['subject' => $t.' No. '.$doc->number.' — '.$company,
                    'body' => "Dear Sirs,\n\nPlease find attached our ".$t.' No. '.$doc->number.' dated '.$date.($amount ? ' for '.$amount : '').($contract ? ' under contract No. '.$contract : '')." (PDF).\n\nKindly confirm receipt.\n\nBest regards,\n"],
            };
            $out[$l]['body'] .= trim($user->name."\n".$company);
        }

        return $out;
    }

    /** What the «E-poçtla göndər» window is opened with. */
    public static function payload(SalesDocument $doc, User $user): array
    {
        $to = self::recipients($doc);

        return ['id' => $doc->id, 'title' => $doc->title().' '.$doc->number, 'action' => route('sales-documents.email', $doc),
            'preview' => route('sales-documents.pdf', [$doc, 'inline' => 1]), 'file' => self::fileName($doc),
            'to' => $to[0] ?? '', 'known' => $to, 'lang' => self::language($doc), 'drafts' => self::drafts($doc, $user)];
    }

    /** The user's mailbox as a mailer: its SMTP server, the IMAP login. */
    public function mailer(MailAccount $account): Mailer
    {
        $s = $account->smtp();

        return Mail::build([
            'transport' => 'smtp',
            'scheme' => $s['encryption'] === 'ssl' ? 'smtps' : 'smtp',   // STARTTLS is negotiated on 587
            'host' => $s['host'],
            'port' => $s['port'],
            'username' => $account->username ?: $account->email,
            'password' => $account->password,
            'timeout' => 25,
        ]);
    }

    /**
     * @param  string[]  $to
     * @param  string[]  $cc
     *
     * @throws \Throwable when the server does not take it (logged in mail_logs either way)
     */
    public function send(MailAccount $account, User $user, array $to, array $cc, string $subject, string $body, string $pdf, string $file): void
    {
        $mail = new DocumentMail($subject, $body, $pdf, $file, $account->email, $user->name, $cc);
        $log = fn (string $status, ?string $error = null) => MailLog::withoutGlobalScopes()->create(['company_id' => tenant()?->id, 'user_id' => $user->id,
            'to' => mb_substr(implode(', ', $to), 0, 250), 'subject' => mb_substr($subject, 0, 250), 'kind' => 'document', 'status' => $status, 'error' => $error, 'transport' => 'mailbox']);
        try {
            $this->mailer($account)->to($to)->send($mail);
        } catch (\Throwable $e) {
            $log('failed', mb_substr(class_basename($e).': '.$e->getMessage(), 0, 1000));

            throw $e;
        }
        $log('sent');
    }
}

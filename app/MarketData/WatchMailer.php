<?php

namespace App\MarketData;

use App\Mail\NextDayWatchMail;
use App\Models\WatchPick;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/** Builds the next-day watch (refreshing stale blocks) and e-mails it. Never throws. */
class WatchMailer
{
    public function __construct(protected WatchSummary $watch, protected Outlook $outlook) {}

    /** @return array{ok: bool, to: ?string, error: ?string} */
    public function send(?string $to = null): array
    {
        $to ??= config('market.mail.to');
        if (! $to) {
            return $this->record(false, null, 'No recipient: set MARKET_MAIL_TO in .env');
        }

        try {
            $data = $this->watch->build(refresh: true);
            $data['outlook'] = $this->outlook->build($data['blocks']->map->data()->all());
            // How the readings checked today (at 3 pm) turned out.
            $data['checked'] = WatchPick::whereDate('next_date', now(config('market.timezone'))->toDateString())
                ->whereIn('outcome', ['hit', 'miss'])->orderBy('kind')->orderBy('id')->get();
            Mail::to($to)->locale(config('market.mail.locale', 'en'))->send(new NextDayWatchMail($data));

            return $this->record(true, $to, null);
        } catch (Throwable $e) {
            $error = $e->getMessage();
            // Gmail closes the connection after rejecting the login, so the last error hides the real one.
            if ($e instanceof TransportExceptionInterface && preg_match('/\b535\b|BadCredentials/', $e->getDebug().$this->smtpLog())) {
                $error = 'Gmail did not accept MAIL_USERNAME / MAIL_PASSWORD. Put a 16-character Google App Password (myaccount.google.com/apppasswords, needs 2-Step Verification) in .env as MAIL_PASSWORD.';
            }
            Log::error('watch mail failed', ['error' => $error]);

            return $this->record(false, $to, $error);
        }
    }

    /** The SMTP conversation so far (Gmail's real reply sits there when a later step fails). */
    protected function smtpLog(): string
    {
        try {
            $t = Mail::mailer()->getSymfonyTransport();

            return $t instanceof \Symfony\Component\Mailer\Transport\Smtp\SmtpTransport ? $t->getStream()->getDebug() : '';
        } catch (Throwable) {
            return '';
        }
    }

    protected function record(bool $ok, ?string $to, ?string $error): array
    {
        $r = ['ok' => $ok, 'to' => $to, 'error' => $error, 'at' => now()->toIso8601String()];
        Cache::forever('watch_mail:last', $r);

        return $r;
    }
}

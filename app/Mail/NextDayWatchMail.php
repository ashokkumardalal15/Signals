<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Daily "next-day watch" e-mail: today's facts, no forecasts or advice. */
class NextDayWatchMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $watch) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('At a glance for :date', ['date' => $this->watch['summary']['next_day']->format('D, d M Y')]).' · Signals');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.next-day-watch', with: $this->watch + ['url' => url('/watch')]);
    }
}

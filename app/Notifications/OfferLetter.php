<?php

namespace App\Notifications;

use App\Models\JobOffer;
use App\Support\Company;
use App\Support\OfferLetterPdf;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The offer, e-mailed to the candidate with the letter attached. */
class OfferLetter extends Notification
{
    public function __construct(private JobOffer $offer) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $o = $this->offer->loadMissing('candidate.opening');
        $first = explode(' ', trim($o->candidate->name))[0];

        return (new MailMessage)->subject('Your job offer from '.Company::name())
            ->greeting("Hello {$first},")
            ->line('Thank you for your time with us. We are pleased to offer you the position of '.$o->candidate->opening->title.'. Your offer letter is attached.')
            ->line('The offer is valid until '.$o->valid_until->format('j F Y').'. To accept, reply to this e-mail or sign and return the letter.')
            ->attachData(OfferLetterPdf::make($o), 'offer-letter.pdf', ['mime' => 'application/pdf']);
    }
}

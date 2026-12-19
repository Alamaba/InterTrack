<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/** Le courriel que les chefs envoyaient à la main : quels agents, quel jour, de quelle heure à quelle heure. */
class SessionOpening extends Mailable
{
    /** @param Collection<string, Collection<int, \App\Models\SessionRequest>> $days demandes regroupées par jour (Y-m-d) */
    public function __construct(public Collection $days) {}

    public function envelope(): Envelope
    {
        $dates = $this->days->keys()->map(fn (string $d) => \Carbon\Carbon::parse($d));

        return new Envelope(subject: $dates->count() === 1
            ? 'Ouverture de session le '.$dates->first()->format('d/m/Y')
            : 'Ouvertures de session du '.$dates->first()->format('d/m').' au '.$dates->last()->format('d/m/Y'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.session-opening-html', text: 'mail.session-opening', with: ['blocks' => $this->blocks()]);
    }

    /** Une entrée par jour : la date, le type (week-end ou soir) et les personnes avec leurs heures, par ordre de début. */
    private function blocks(): array
    {
        return $this->days->map(function (Collection $requests, string $date) {
            $day = \Carbon\Carbon::parse($date);
            $people = $requests->flatMap(fn ($r) => $r->people())
                ->sortBy(fn (array $p) => $p['starts_at'].$p['name'])->values()->all();

            return [
                'day' => $day,
                'weekend' => \App\Models\SessionRequest::kindFor($day) === 'weekend',
                'people' => $people,
            ];
        })->values()->all();
    }
}

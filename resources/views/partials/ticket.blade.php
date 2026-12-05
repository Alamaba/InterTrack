@php
    $details = $departure->detailsVisibleTo($me);
    $calendar = \App\Support\WorkCalendar::get();
    $total = max(1, $calendar->minutesBetween($departure->departed_at, $departure->expected_return_at));
    $progress = $departure->isLate() ? 100 : min(100, max(5, $calendar->minutesBetween($departure->departed_at, now()) / $total * 100));
    $personal = $departure->type->value === 'personnel';
@endphp
<article @class(['ticket', 'late' => $departure->isLate()])>
    <div class="top">
        @include('partials.avatar', ['user' => $person, 'class' => $personal ? 'perso' : 'out'])
        <div class="grow">
            <strong>{{ $person->name }}</strong>
            <div class="muted small">{{ $person->affectation() }}</div>
        </div>
        <span class="badge b-{{ $departure->type->value }}">{{ $departure->type->label() }}</span>
    </div>
    <div class="body">
        @if ($details)
            <div class="where">{{ $departure->destination ?: 'Sortie' }}</div>
            <p class="muted small">{{ $departure->reason }}</p>
        @else
            <div class="where">Sortie personnelle</div>
            <p class="muted small">Détails réservés aux chefs.</p>
        @endif
    </div>
    <div class="foot">
        <div class="times">
            <div><div class="muted small">Départ</div><span class="time">{{ $departure->departed_at->format('H:i') }}</span></div>
            <div style="text-align:right">
                <div class="muted small">Retour {{ $departure->expected_return_at->isToday() ? 'prévu' : 'le '.$departure->expected_return_at->format('d/m') }}</div>
                <span class="time">{{ $departure->expected_return_at->format('H:i') }}</span>
            </div>
        </div>
        <div class="bar"><i style="width: {{ round($progress) }}%"></i></div>
        <div class="row between">
            <div class="countdown">@include('partials.icon', ['name' => 'clock']) <span data-until="{{ $departure->expected_return_at->timestamp }}" data-late="{{ $departure->lateMinutes() }}">{{ $departure->isLate() ? 'En retard' : 'En cours' }}</span></div>
            @if ($departure->extended_minutes)<span class="badge b-neutral">Prolongé de {{ \App\Models\Departure::duration($departure->extended_minutes) }}</span>@endif
        </div>
        @if ($departure->isManagedBy($me))
            <form method="post" action="{{ route('departures.mark-returned', $departure) }}" class="mark-back" data-confirm="Enregistrer le retour de {{ $person->name }} ?">
                @csrf
                <select name="minutes_ago" aria-label="Heure du retour">
                    <option value="0">À l'instant</option><option value="15">Il y a 15 min</option><option value="30">Il y a 30 min</option><option value="60">Il y a 1 h</option><option value="120">Il y a 2 h</option>
                </select>
                <button class="btn btn-sm btn-dark">Marquer rentré</button>
            </form>
        @endif
    </div>
</article>

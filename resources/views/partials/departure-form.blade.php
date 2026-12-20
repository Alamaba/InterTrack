@php
    $reasons = [
        'professionnel' => ['Dépannage', 'Maintenance', 'Installation', 'Réunion extérieure', 'Livraison de matériel'],
        'personnel' => ['Consultation médicale', 'Démarche administrative', 'Urgence familiale', 'Course personnelle'],
    ];
    $history = auth()->user()->departures()->latest('id')->limit(30)->get();
    // Le préfixe des exemples n'est jamais recopié : le nettoyage supprimerait un vrai départ.
    $clean = fn (string $text) => trim(str_replace(\Database\Seeders\HistorySeeder::MARK, '', $text));
    $last = $history->first();
    $places = $history->pluck('destination')->filter()->unique()->take(4);
    $calendar = \App\Support\WorkCalendar::get();
    $closes = $calendar->day(now())[1] ?? now()->endOfDay();
@endphp
<form method="post" action="{{ route('departures.store') }}" class="stack" data-departure-form data-today="{{ now()->format('Y-m-d') }}" data-closes="{{ $closes->format('H:i') }}">
    @csrf
    <input type="hidden" name="_form" value="departure">
    @if ($errors->any() && old('_form') === 'departure')<div class="notice ko" role="alert">{{ $errors->first() }}</div>@endif

    @if ($last)
        <button type="button" class="repeat" data-repeat data-type="{{ $last->type->value }}" data-motive="{{ $clean($last->reason) }}" data-destination="{{ $last->destination }}"
            data-length="{{ $last->expected_return_at ? max(15, min(480, $calendar->minutesBetween($last->departed_at ?? $last->created_at, $last->expected_return_at) - $last->extended_minutes)) : 60 }}">
            @include('partials.icon', ['name' => 'repeat'])
            <span class="grow"><strong>Refaire mon dernier départ</strong><span class="muted small">{{ $last->type->label() }} · {{ $last->destination ?: $clean($last->reason) }}</span></span>
        </button>
    @endif

    <div class="choices" role="radiogroup" aria-label="Type de départ">
        <label class="choice">
            <input type="radio" name="type" value="professionnel" @checked(old('type', 'professionnel') === 'professionnel')>
            <div><strong>@include('partials.icon', ['name' => 'briefcase']) Professionnel</strong><span class="muted small">Intervention ou mission, signalée aussitôt.</span></div>
        </label>
        <label class="choice perso">
            <input type="radio" name="type" value="personnel" @checked(old('type') === 'personnel')>
            <div><strong>@include('partials.icon', ['name' => 'user']) Personnel</strong><span class="muted small">Validé par votre chef avant de partir.</span></div>
        </label>
    </div>

    <div class="notice info small" data-personal-hint hidden>Vos collègues verront seulement « Personnel ». Le motif et le lieu sont réservés à vos chefs.</div>

    <div class="field">
        <label for="reason">Motif</label>
        @foreach ($reasons as $type => $list)
            <div class="chips" data-for="{{ $type }}">
                @foreach ($list as $reason)<button type="button" class="chip" data-reason="{{ $reason }}">{{ $reason }}</button>@endforeach
            </div>
        @endforeach
        <textarea id="reason" name="reason" maxlength="500" required placeholder="Touchez une suggestion ou précisez…">{{ old('reason') }}</textarea>
    </div>
    <div class="field">
        <label for="destination" data-destination-label>Où allez-vous ?</label>
        @if ($places->isNotEmpty())
            <div class="chips">@foreach ($places as $place)<button type="button" class="chip" data-place="{{ $place }}">{{ $place }}</button>@endforeach</div>
        @endif
        <input id="destination" name="destination" value="{{ old('destination') }}" maxlength="150">
    </div>
    <div class="field" data-planned hidden>
        <label for="planned_start_at">Départ souhaité <span class="muted small">(facultatif)</span></label>
        <div class="chips">
            <button type="button" class="chip active" data-start="">Dès l'accord</button>
            @foreach ([30 => '30 min', 60 => '1 h', 120 => '2 h'] as $minutes => $label)
                <button type="button" class="chip" data-start="{{ $minutes }}">Dans {{ $label }}</button>
            @endforeach
        </div>
        <input id="planned_start_at" type="datetime-local" name="planned_start_at" value="{{ old('planned_start_at') }}">
    </div>
    <div class="field" data-return>
        <label for="expected_return_at">Retour prévu</label>
        <div class="chips">
            @foreach ([30 => '30 min', 60 => '1 h', 120 => '2 h', 240 => '4 h'] as $minutes => $label)
                <button type="button" class="chip" data-minutes="{{ $minutes }}">Dans {{ $label }}</button>
            @endforeach
            <button type="button" class="chip" data-end>Fin de journée</button>
        </div>
        <span class="muted small">Aujourd'hui, au plus tard à {{ $closes->format('H\hi') }}. La pause ne compte pas.</span>
        <input id="expected_return_at" type="datetime-local" name="expected_return_at" value="{{ old('expected_return_at') }}" required>
    </div>
    <button class="btn btn-primary btn-lg btn-block" data-submit>Signaler mon départ</button>
</form>

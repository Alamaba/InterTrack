    @php
        $team = $team->sortBy(fn ($u) => $u->role->value === 'agent' ? 1 : 0);
        $in = $team->filter(fn ($u) => $u->openDeparture?->status !== \App\Enums\DepartureStatus::EnCours)->count();
    @endphp
    <div class="card team" data-team>
        <header>
            <div class="row between"><h3>{{ $title }}</h3><span class="small muted"><strong>{{ $in }}</strong> / {{ $team->count() }} présents</span></div>
            <div class="bar"><i style="width: {{ $team->count() ? round($in / $team->count() * 100) : 0 }}%"></i></div>
        </header>
        @forelse ($team as $person)
            @php
                $current = $person->openDeparture?->status === \App\Enums\DepartureStatus::EnCours ? $person->openDeparture : null;
                $personal = $current?->type->value === 'personnel';
            @endphp
            <div class="person" data-person="{{ $person->name }}" data-state="{{ $current ? 'out' : 'in' }}">
                @include('partials.avatar', ['user' => $person, 'class' => 'presence'.($personal ? ' perso' : ($current ? ' out' : ''))])
                <div class="grow">
                    <strong>{{ $person->name }}{{ $person->is($me) ? ' (vous)' : '' }}</strong>
                    <div class="muted small">{{ $person->role->label() }}{{ in_array($person->id, $deputies, true) ? ' · intérim' : '' }}</div>
                </div>
                @if ($current)
                    <span class="badge b-{{ $current->type->value }}">{{ $current->type->label() }}@if ($current->expected_return_at) · {{ $current->expected_return_at->format('H:i') }}@endif</span>
                @endif
                @if ($person->phone && ! $person->is($me))
                    <a class="call" href="tel:{{ $person->phone }}" title="{{ $person->phone }}" aria-label="Appeler {{ $person->name }}">@include('partials.icon', ['name' => 'phone'])</a>
                @endif
            </div>
        @empty
            <p class="muted small person">Aucun membre.</p>
        @endforelse
    </div>

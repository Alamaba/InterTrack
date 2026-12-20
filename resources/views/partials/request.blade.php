@php $extension = $departure->status === \App\Enums\DepartureStatus::EnCours; @endphp
<article class="card requests">
    <div class="request-info">
        <div class="row" style="flex-wrap:nowrap">
            @include('partials.avatar', ['user' => $departure->user, 'class' => 'perso'])
            <div class="grow"><strong>{{ $departure->user->name }}</strong><div class="muted small">{{ $departure->unitName() }} · {{ $departure->created_at->diffForHumans() }}</div></div>
            <span class="badge {{ $extension ? 'b-personnel' : 'b-en_attente' }}">{{ $extension ? 'Prolongation' : 'Nouveau départ' }}</span>
        </div>
        <div class="quote">
            <strong>{{ $departure->reason }}</strong>
            @if ($departure->destination)<div class="muted small">Lieu : {{ $departure->destination }}</div>@endif
            @if ($extension && $departure->extension_note)<div class="small">Prolongation : {{ $departure->extension_note }}</div>@endif
        </div>
        <div class="row between small">
            @if ($extension)
                <span>Demande <strong>+ {{ \App\Models\Departure::duration($departure->extension_requested) }}</strong> (retour actuel {{ $departure->expected_return_at->format('H:i') }})</span>
            @else
                <span>@if ($departure->planned_start_at)Départ à <strong>{{ $departure->planned_start_at->format('H:i') }}</strong>, retour @else Retour prévu @endif le <strong>{{ $departure->expected_return_at->format('d/m à H:i') }}</strong></span>
                @if ($departure->expected_return_at->isPast())<span class="badge b-retard">Horaire dépassé</span>@endif
            @endif
        </div>
    </div>
    <div class="request-actions">
        @if ($extension)
            <form method="post" action="{{ route('validations.extension', $departure) }}">@csrf<input type="hidden" name="decision" value="accept"><button class="btn btn-ok btn-block">@include('partials.icon', ['name' => 'check']) Accorder</button></form>
            <form method="post" action="{{ route('validations.extension', $departure) }}" data-confirm="Refuser la prolongation de {{ $departure->user->name }} ?">@csrf<input type="hidden" name="decision" value="refuse"><button class="btn btn-danger btn-block">Refuser</button></form>
        @else
            <a class="btn btn-ok btn-block" href="{{ route('validations.review', $departure) }}">@include('partials.icon', ['name' => 'pen']) Voir la fiche et signer</a>
            <form method="post" action="{{ route('validations.refuse', $departure) }}" class="row" style="flex-wrap:nowrap" data-confirm="Refuser la demande de {{ $departure->user->name }} ?">
                @csrf
                <input name="refusal_reason" maxlength="200" placeholder="Raison du refus" aria-label="Raison du refus" data-keep>
                <button class="btn btn-danger">Refuser</button>
            </form>
        @endif
    </div>
</article>

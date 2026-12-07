@php
    // Après une erreur, seul le formulaire envoyé retrouve la saisie.
    $mine = old('position') === $post['key'];
    $from = $mine ? old('starts_on') : today()->format('Y-m-d');
    $to = $mine ? old('ends_on') : '';
@endphp
<form method="post" action="{{ route('interim.store') }}" class="stack interim-form" data-interim data-today="{{ today()->format('Y-m-d') }}">
    @csrf
    <input type="hidden" name="position" value="{{ $post['key'] }}">
    @if ($mine && $errors->any())<div class="notice ko" role="alert">{{ $errors->first() }}</div>@endif

    <fieldset>
        <legend><span class="num">1</span> Qui assure l'intérim ?</legend>
        <div class="people">
            @foreach ($post['candidates'] as $candidate)
                <label class="pick">
                    <input type="radio" name="user_id" value="{{ $candidate->id }}" data-name="{{ $candidate->name }}" required @checked($mine && (int) old('user_id') === $candidate->id)>
                    <span>@include('partials.avatar', ['user' => $candidate, 'class' => ''])<strong>{{ $candidate->name }}</strong></span>
                </label>
            @endforeach
        </div>
    </fieldset>

    <fieldset>
        <legend><span class="num">2</span> Pendant combien de temps ?</legend>
        <div class="chips">
            <button type="button" class="chip" data-span="0">Aujourd'hui</button>
            <button type="button" class="chip" data-span="week">Jusqu'à jeudi</button>
            <button type="button" class="chip" data-span="6">1 semaine</button>
            <button type="button" class="chip" data-span="13">2 semaines</button>
            <button type="button" class="chip" data-span="29">1 mois</button>
        </div>
        <div class="period">
            <div class="field"><label for="from-{{ $post['key'] }}">Du</label><input id="from-{{ $post['key'] }}" type="date" name="starts_on" data-fr-date data-min="{{ today()->format('Y-m-d') }}" value="{{ $from }}"></div>
            <div class="field"><label for="to-{{ $post['key'] }}">Au (inclus)</label><input id="to-{{ $post['key'] }}" type="date" name="ends_on" data-fr-date data-min="{{ today()->format('Y-m-d') }}" value="{{ $to }}"></div>
        </div>
    </fieldset>

    <p class="recap" data-recap aria-live="polite" hidden></p>
    <button class="btn btn-primary btn-lg btn-block">@include('partials.icon', ['name' => 'check']) Désigner l'intérim</button>
</form>

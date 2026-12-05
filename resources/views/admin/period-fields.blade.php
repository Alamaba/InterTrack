@php
    $times = collect(range(5 * 4, 21 * 4))->map(fn ($q) => sprintf('%02d:%02d', intdiv($q, 4), $q % 4 * 15));
    $uid = $period->id ?? 'new';
@endphp
<div class="form-grid">
    <div class="field"><label for="name-{{ $uid }}">Nom</label><input id="name-{{ $uid }}" name="name" value="{{ $period->name }}" placeholder="Horaire d'été" required maxlength="60"></div>
    @unless ($period->is_default)
        <div class="field"><label for="from-{{ $uid }}">Du</label><input id="from-{{ $uid }}" type="date" name="starts_on" value="{{ $period->starts_on?->format('Y-m-d') }}" data-fr-date></div>
        <div class="field"><label for="to-{{ $uid }}">Au</label><input id="to-{{ $uid }}" type="date" name="ends_on" value="{{ $period->ends_on?->format('Y-m-d') }}" data-fr-date></div>
    @endunless
    @foreach (['opens' => ['Début', '08:00'], 'closes' => ['Fin', '14:45'], 'break_starts' => ['Début de pause', null], 'break_ends' => ['Fin de pause', null]] as $field => [$label, $fallback])
        <div class="field"><label for="{{ $field }}-{{ $uid }}">{{ $label }}</label>
            <select id="{{ $field }}-{{ $uid }}" name="{{ $field }}" data-grid>
                @if (str_starts_with($field, 'break'))<option value="">Sans pause</option>@endif
                @foreach ($times as $time)<option value="{{ $time }}" @selected(($period->exists ? $period->{$field} : $fallback) === $time)>{{ \App\Models\WorkPeriod::label($time) }}</option>@endforeach
            </select>
        </div>
    @endforeach
</div>

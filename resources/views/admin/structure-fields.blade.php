<div class="field">
    <label for="name">Nom {{ in_array($config['one'], ['section', 'cellule'], true) ? 'de la '.$config['one'] : 'du '.$config['one'] }}</label>
    <input id="name" name="name" value="{{ old('name', $item?->name) }}" required maxlength="120">
</div>
@if ($config['parent'])
    <div class="field">
        <label for="parent">{{ $config['parent']['label'] }}</label>
        <select id="parent" name="{{ $config['parent']['key'] }}" required>
            <option value="">Choisir…</option>
            @foreach ($parents as $parent)
                <option value="{{ $parent->id }}" @selected((int) old($config['parent']['key'], $item?->{$config['parent']['key']}) === $parent->id)>{{ $parent->name }}</option>
            @endforeach
        </select>
    </div>
@endif

<button type="button" class="{{ ($compact ?? false) ? 'iconbtn theme-toggle' : 'theme-toggle' }}" data-theme-toggle aria-label="Changer de thème" title="Clair / sombre">
    <span class="when-light">@include('partials.icon', ['name' => 'moon'])</span>
    <span class="when-dark">@include('partials.icon', ['name' => 'sun'])</span>
    @unless ($compact ?? false)<span class="when-light">Mode sombre</span><span class="when-dark">Mode clair</span>@endunless
</button>

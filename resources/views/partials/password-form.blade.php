@include('partials.password-field', ['name' => 'current_password', 'label' => 'Mot de passe actuel', 'auto' => 'current-password', 'id' => 'current_password'])
@include('partials.password-field', ['name' => 'password', 'label' => 'Nouveau mot de passe', 'auto' => 'new-password', 'id' => 'password'])
<span class="muted small" style="margin-top:-10px">{{ \App\Support\StrongPassword::HINT }}</span>
@include('partials.password-field', ['name' => 'password_confirmation', 'label' => 'Confirmation', 'auto' => 'new-password', 'id' => 'password_confirmation'])

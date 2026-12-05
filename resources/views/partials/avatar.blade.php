<span class="avatar {{ $class ?? '' }}">@if ($user->photo_path)<img src="{{ $user->photoUrl() }}" alt="" loading="lazy">@else{{ $user->initials() }}@endif</span>

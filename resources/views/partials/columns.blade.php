@php
    $peak = max(array_map(fn ($c) => $c['pro'] + $c['perso'], $columns) ?: [0]);
    $max = max(4, (int) ceil($peak / 4) * 4);
    $every = max(1, (int) ceil(count($columns) / 7));
@endphp
<div class="plot">
    <div class="yaxis">@foreach ([4, 3, 2, 1, 0] as $step)<span>{{ $max / 4 * $step }}</span>@endforeach</div>
    <div class="area">
        @foreach ([25, 50, 75, 100] as $level)<span class="gridline" style="bottom: {{ $level }}%"></span>@endforeach
        @foreach ($columns as $column)
            @php $tip = $column['label']."\nProfessionnel : ".$column['pro']."\nPersonnel : ".$column['perso']; @endphp
            <div class="col" tabindex="0" data-tip="{{ $tip }}" aria-label="{{ $tip }}">
                @if ($column['perso'])<i class="perso" style="height: {{ $column['perso'] / $max * 100 }}%"></i>@endif
                @if ($column['pro'])<i style="height: {{ $column['pro'] / $max * 100 }}%"></i>@endif
            </div>
        @endforeach
    </div>
    <div class="xaxis">@foreach ($columns as $column)<span>{{ $loop->index % $every === 0 ? $column['axis'] : '' }}</span>@endforeach</div>
</div>

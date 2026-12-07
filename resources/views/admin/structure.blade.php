@extends('layouts.app')
@section('title', $config['title'])

@section('content')
@php $icon = ['departements' => 'building', 'services' => 'briefcase', 'sections' => 'layers', 'cellules' => 'cell'][$kind]; @endphp
<div class="hero"><div><div class="eyebrow">Organisation</div><h1>{{ $config['title'] }}</h1><p>{{ $items->count() }} élément{{ $items->count() > 1 ? 's' : '' }}</p></div></div>

@if ($config['parent'] && $parents->isEmpty())
    <div class="notice info" style="margin-bottom:18px">Créez d'abord un {{ mb_strtolower($config['parent']['label']) }}.</div>
@else
    <form method="post" action="{{ route('admin.structure.store', $kind) }}" class="card form-grid" style="margin-bottom:22px">
        @csrf
        @include('admin.structure-fields', ['item' => null])
        <div style="align-self:end"><button class="btn btn-primary btn-block">@include('partials.icon', ['name' => 'plus']) Ajouter</button></div>
    </form>
@endif

@if ($items->isEmpty())
    <div class="empty"><span class="ring"></span><strong>Rien pour le moment</strong>Utilisez le formulaire ci-dessus.</div>
@else
    <div class="grid">
        @foreach ($items as $item)
            <div class="tile" style="gap:12px">
                <span class="glyph">@include('partials.icon', ['name' => $icon])</span>
                <div style="padding-right:60px;min-height:48px">
                    <h3>{{ $item->name }}</h3>
                    @if ($config['parent'])<div class="muted small">{{ $item->{$config['parent']['relation']}->name }}</div>@endif
                </div>
                <div class="row">
                    @if ($kind === 'departements')<span class="badge b-neutral">{{ $item->services_count }} service(s)</span>@if ($item->cells_count)<span class="badge b-neutral">{{ $item->cells_count }} cellule(s)</span>@endif @endif
                    @if ($kind === 'services')<span class="badge b-neutral">{{ $item->sections_count }} section(s)</span>@endif
                    <span class="badge b-present">{{ $item->users_count }} compte(s)</span>
                </div>
                <div class="row">
                    <a class="btn btn-sm" href="{{ route('admin.structure.edit', [$kind, $item->id]) }}">Modifier</a>
                    <form method="post" action="{{ route('admin.structure.destroy', [$kind, $item->id]) }}" data-confirm="Supprimer « {{ $item->name }} » ?">@csrf @method('DELETE')<button class="btn btn-sm btn-danger">Supprimer</button></form>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection

@extends('layouts.app')
@section('title', 'Administration')

@section('content')
@php
    $icons = ['Départements' => 'building', 'Services' => 'briefcase', 'Sections' => 'layers', 'Cellules' => 'cell', 'Comptes' => 'users'];
    $chief = fn (string $role, string $column, int $id) => $chiefs->first(fn ($u) => $u->role->value === $role && $u->{$column} === $id)?->name;
@endphp
<div class="hero">
    <div><div class="eyebrow">Administration</div><h1>Votre <span>organisation</span></h1><p>Départements, services, sections, cellules et comptes au même endroit.</p></div>
    <a class="btn btn-primary btn-lg hero-action" href="{{ route('admin.users.create') }}">@include('partials.icon', ['name' => 'plus']) Nouveau compte</a>
</div>

<div class="tiles">
    @foreach ($counts as $label => [$count, $url])
        <a class="tile" href="{{ $url }}"><span class="glyph">@include('partials.icon', ['name' => $icons[$label]])</span><strong class="big">{{ $count }}</strong><span class="muted">{{ $label }}</span></a>
    @endforeach
</div>

<div class="guide">
    {{-- Les cellules sont facultatives : elles ne font pas partie des étapes de mise en route. --}}
    @foreach (\Illuminate\Support\Arr::except($counts, 'Cellules') as $label => [$count, $url])
        @php $done = $label === 'Comptes' ? $count > 1 : $count > 0; @endphp
        <a href="{{ $url }}" @class(['done' => $done])><span class="num">@if ($done) @include('partials.icon', ['name' => 'check']) @else {{ $loop->iteration }} @endif</span> {{ $label }}</a>
    @endforeach
</div>

<div class="section-title"><h2>Organigramme</h2></div>
<div class="stack">
    @forelse ($departments as $department)
        <div class="card">
            <div class="row between">
                <div><div class="eyebrow">Département</div><h2>{{ $department->name }}</h2></div>
                <span @class(['badge', 'b-neutral' => $chief('chef_departement', 'department_id', $department->id), 'b-en_attente' => ! $chief('chef_departement', 'department_id', $department->id)])>Chef : {{ $chief('chef_departement', 'department_id', $department->id) ?? 'à désigner' }}</span>
            </div>
            <div class="org">
                @forelse ($department->services as $service)
                    @if ($service->is_cell)
                        <div class="node">
                            <header><span class="badge b-neutral">Cellule</span><h3>{{ $service->name }}</h3><div class="muted small">Responsable : {{ $chief('responsable', 'service_id', $service->id) ?? 'à désigner' }}</div></header>
                            <div class="leaf"><div>Membres</div><span class="badge b-neutral">{{ $service->users_count }} pers.</span></div>
                        </div>
                        @continue
                    @endif
                    <div class="node">
                        <header><h3>{{ $service->name }}</h3><div class="muted small">Chef : {{ $chief('chef_service', 'service_id', $service->id) ?? 'à désigner' }}</div></header>
                        @forelse ($service->sections as $section)
                            <div class="leaf"><div><strong>{{ $section->name }}</strong><div class="muted small">Chef : {{ $chief('chef_section', 'section_id', $section->id) ?? 'à désigner' }}</div></div><span class="badge b-neutral">{{ $section->users_count }} pers.</span></div>
                        @empty
                            <div class="leaf muted small">Aucune section.</div>
                        @endforelse
                    </div>
                @empty
                    <span class="muted small">Aucun service.</span>
                @endforelse
            </div>
        </div>
    @empty
        <div class="empty"><span class="ring"></span><strong>Commencez par un département</strong><a class="btn btn-primary" href="{{ route('admin.structure.index', 'departements') }}">Créer un département</a></div>
    @endforelse
</div>
@endsection

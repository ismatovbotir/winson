@extends('admin.layout')

{{-- General & contacts / SEO & analytics tabs (SettingController). --}}
@section('title', __('admin.settings.tabs.'.$tab).' — '.__('admin.settings.title'))

@section('content')
    @include('admin.partials.page-header', [
        'title' => __('admin.settings.title'),
        'subtitle' => __('admin.settings.subtitle'),
    ])

    @include('admin.settings._tabs')

    <form method="POST" action="{{ $formAction }}" class="space-y-6">
        @csrf
        @method('PUT')

        @include('admin.settings._groups')

        @include('admin.partials.form-actions')
    </form>
@endsection

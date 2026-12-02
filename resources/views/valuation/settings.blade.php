@extends('layouts.app')

@section('title', __('valuation.nav'))

@section('content')
    <h1 class="flex items-center gap-2 text-xl font-bold mb-5">
        <span class="material-symbols-outlined text-[24px] text-secondary">price_check</span>{{ __('valuation.nav') }}
    </h1>
    <livewire:valuation.market-settings />
@endsection

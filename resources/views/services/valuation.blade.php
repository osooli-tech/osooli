@extends($layout ?? 'layouts.app')

@section('title', __('nav.services_valuation'))

@section('content')
{{-- The owner's valuation calculator, kept exactly as he built it, in its own frame so its styles stay its own. --}}
<iframe src="{{ $frame }}" title="{{ __('nav.services_valuation') }}"
        class="w-full rounded-2xl border border-outline-variant dark:border-white/10 bg-white"
        style="height: calc(100vh - 7rem)"></iframe>
@endsection

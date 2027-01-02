@extends($layout ?? 'layouts.app')

@section('title', __('nav.services_valuation'))

@section('content')
{{-- The owner's valuation calculator, kept exactly as he built it, in its own frame so its styles stay its own.
     It sets the frame's height to its content, so the page has one scroll; the height here is only until then. --}}
<iframe src="{{ $frame }}" title="{{ __('nav.services_valuation') }}"
        class="w-full rounded-2xl bg-transparent"
        style="height: calc(100vh - 7rem)"></iframe>
@endsection

@props(['no'])

{{-- A parcel's number; a merged one is shortened, with the whole of it on hover. --}}
@php $short = \App\Support\ParcelNumber::short($no); @endphp
<span {{ $attributes }} @if ($short !== $no) title="{{ $no }}" @endif>{{ $short ?? '—' }}</span>

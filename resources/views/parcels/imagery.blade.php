@extends('layouts.app')

@section('title', __('parcels.imagery_title'))

@section('content')
    <x-parcel-imagery :parcel="$parcel" :geojson="$parcelGeojson" :url="$timelineUrl" :back="$backUrl" />
@endsection

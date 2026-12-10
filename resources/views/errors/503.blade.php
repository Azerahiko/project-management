@extends('errors.layout')

@section('title', 'Sedang Dalam Pemeliharaan')
@section('eyebrow', 'PEMELIHARAAN TERJADWAL')
@section('status_code', '503')
@section('status_text', 'Service Unavailable')
@section('illustration', '/images/errors/error-server.jpg')
@section('header', 'Sedang Dalam Pemeliharaan')
@section('message', 'Tim kami sedang melakukan pembaruan dan pemeliharaan singkat agar ruang kerja tetap cepat dan andal. Silakan coba muat ulang beberapa menit lagi.')

@section('primary_action')
    <button type="button" class="btn btn-gold" onclick="window.location.reload()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12a9 9 0 1 1-2.64-6.36"/>
            <path d="M21 3v6h-6"/>
        </svg>
        <span>Muat Ulang Halaman</span>
    </button>
@endsection

@section('secondary_action')
    <a href="{{ url('/') }}" class="btn btn-secondary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 10.5L12 3l9 7.5"/>
            <path d="M5 9.5V20a1 1 0 0 0 1 1h4v-6h4v6h4a1 1 0 0 0 1-1V9.5"/>
        </svg>
        <span>Kembali ke Beranda</span>
    </a>
@endsection

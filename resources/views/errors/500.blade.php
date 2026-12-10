@extends('errors.layout')

@section('title', 'Gangguan Sementara di Server')
@section('eyebrow', 'GANGGUAN SISTEM')
@section('status_code', '500')
@section('status_text', 'Server Error')
@section('illustration', '/images/errors/error-server.jpg')
@section('header', 'Terjadi Gangguan di Server')
@section('message', 'Maaf, sistem mengalami kendala sementara saat memproses permintaan Anda. Coba muat ulang halaman beberapa saat lagi atau kembali ke beranda.')

@section('secondary_action')
    <button type="button" class="btn btn-secondary" onclick="window.location.reload()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12a9 9 0 1 1-2.64-6.36"/>
            <path d="M21 3v6h-6"/>
        </svg>
        <span>Muat Ulang</span>
    </button>
@endsection

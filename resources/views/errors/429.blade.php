@extends('errors.layout')

@php
    $raw = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $generic = ['', 'Too Many Attempts.'];
    $displayMessage = in_array($raw, $generic, true)
        ? 'Terlalu banyak permintaan dalam waktu singkat. Demi keamanan ruang kerja, akses dibatasi sementara. Silakan tunggu sebentar lalu coba lagi.'
        : $raw;
@endphp

@section('title', 'Batas Permintaan Terlampaui')
@section('eyebrow', 'BATAS KECEPATAN')
@section('status_code', '429')
@section('status_text', 'Too Many Requests')
@section('illustration', '/images/errors/error-429.jpg')
@section('header', 'Batas Percobaan Terlampaui')
@section('message', $displayMessage)

@section('secondary_action')
    <button type="button" class="btn btn-secondary" onclick="window.location.reload()">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 12a9 9 0 1 1-2.64-6.36"/>
            <path d="M21 3v6h-6"/>
        </svg>
        <span>Coba Lagi</span>
    </button>
@endsection

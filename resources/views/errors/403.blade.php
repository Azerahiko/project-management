@extends('errors.layout')

@php
    $raw = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $generic = ['', 'This action is unauthorized.', 'Unauthorized.', 'Forbidden'];
    $displayMessage = in_array($raw, $generic, true)
        ? 'Anda tidak memiliki izin untuk membuka halaman atau melakukan tindakan ini. Hubungi administrator ruang kerja jika Anda memerlukan akses tambahan.'
        : $raw;
@endphp

@section('title', 'Akses Dibatasi')
@section('eyebrow', 'OTORISASI PERAN')
@section('status_code', '403')
@section('status_text', 'Forbidden')
@section('illustration', '/images/errors/error-403.jpg')
@section('header', 'Akses Dibatasi')
@section('message', $displayMessage)

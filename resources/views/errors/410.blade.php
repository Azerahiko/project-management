@extends('errors.layout')

@php
    $raw = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $displayMessage = $raw !== ''
        ? $raw
        : 'Undangan atau tautan aktivasi ini sudah kedaluwarsa atau telah digunakan sebelumnya. Hubungi administrator Anda untuk mendapatkan tautan baru.';
@endphp

@section('title', 'Tautan Tidak Berlaku')
@section('eyebrow', 'TAUTAN KEDALUWARSA')
@section('status_code', '410')
@section('status_text', 'Gone')
@section('illustration', '/images/errors/error-429.jpg')
@section('header', 'Tautan Tidak Berlaku')
@section('message', $displayMessage)

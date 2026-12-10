@extends('errors.layout')

@php
    $raw = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $isTechnical = $raw === ''
        || str_starts_with($raw, 'The route ')
        || str_starts_with($raw, 'No query results for model');
    $displayMessage = $isTechnical
        ? 'Ups! Halaman yang kamu cari tidak dapat ditemukan, sudah dipindahkan, atau tautannya tidak lagi tersedia.'
        : $raw;
@endphp

@section('title', 'Halaman Tidak Ditemukan')
@section('eyebrow', 'HALAMAN TIDAK TERSEDIA')
@section('status_code', '404')
@section('status_text', 'Not Found')
@section('illustration', '/images/errors/error-404.jpg')
@section('header', 'Halaman Tidak Ditemukan')
@section('message', $displayMessage)

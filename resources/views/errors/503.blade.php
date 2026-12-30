@extends('errors.layout')

@section('title', 'Layanan Sedang Pemeliharaan (503)')
@section('badge', 'HTTP 503 · Pemeliharaan')
@section('badge_class', 'badge-teal')
@section('heading', 'SIRAPI Sedang Dalam Pemeliharaan')
@section('message', 'Layanan ditutup sementara untuk pembaruan atau perawatan sistem agar tetap aman dan lancar digunakan.')

@section('actions')
    <a href="{{ url('/') }}" class="btn-primary">Coba Muat Ulang</a>
@endsection

@section('note', 'Silakan kembali beberapa menit lagi. Dokumen yang sudah terkirim tetap tersimpan aman.')
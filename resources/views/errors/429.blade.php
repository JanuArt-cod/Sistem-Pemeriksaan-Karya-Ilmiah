@extends('errors.layout')

@section('title', 'Terlalu Banyak Permintaan (429)')
@section('badge', 'HTTP 429 · Batas Permintaan')
@section('badge_class', 'badge-amber')
@section('heading', 'Mohon Tunggu Sebentar')
@section('message', 'Terlalu banyak permintaan dikirim dalam waktu singkat. Sistem membatasi akses sementara untuk menjaga stabilitas layanan.')

@section('actions')
    <a href="{{ url('/') }}" class="btn-primary">Kembali ke Beranda</a>
@endsection

@section('note', 'Silakan tunggu sekitar 1 menit lalu coba kembali.')
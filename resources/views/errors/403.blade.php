@extends('errors.layout')

@section('title', 'Akses Ditolak (403)')
@section('badge', 'HTTP 403 · Akses Ditolak')
@section('badge_class', 'badge-rose')
@section('heading', 'Anda Tidak Memiliki Akses')
@section('message', 'Halaman atau tindakan ini dibatasi dan tidak dapat dibuka dengan permintaan Anda saat ini.')

@section('actions')
    @if (request()->is('admin') || request()->is('admin/*'))
        <a href="{{ url('/admin/dashboard') }}" class="btn-primary">Kembali ke Dashboard Admin</a>
    @else
        <a href="{{ url('/') }}" class="btn-primary">Kembali ke Beranda</a>
    @endif
@endsection

@section('note', 'Jika Anda merasa ini adalah kekeliruan, silakan hubungi pembimbing atau administrator sekolah.')
@extends('errors.layout')

@section('title', 'Terjadi Kendala di Server (500)')
@section('badge', 'HTTP 500 · Kendala Internal')
@section('badge_class', 'badge-rose')
@section('heading', 'Terjadi Kendala pada Server')
@section('message', 'Sistem belum dapat memproses permintaan Anda saat ini. Tim pengelola dapat meninjau catatan kejadian tanpa menampilkan detail teknis di halaman ini.')

@section('actions')
    <a href="{{ url('/') }}" class="btn-primary">Kembali ke Beranda</a>
@endsection

@section('note', 'Silakan coba beberapa saat lagi. Jika kendala berulang, hubungi pembimbing PKL Anda.')
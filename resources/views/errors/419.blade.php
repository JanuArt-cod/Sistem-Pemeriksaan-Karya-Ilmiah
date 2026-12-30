@extends('errors.layout')

@section('title', 'Sesi Formulir Kedaluwarsa (419)')
@section('badge', 'HTTP 419 · Sesi Kedaluwarsa')
@section('badge_class', 'badge-amber')
@section('heading', 'Halaman Terlalu Lama Terbuka')
@section('message', 'Demi keamanan, masa berlaku sesi formulir telah berakhir sebelum data dikirim.')

@section('tips')
    <div class="tips">
        <strong>Langkah selanjutnya:</strong>
        <ul>
            <li>Kembali ke halaman sebelumnya lalu muat ulang (refresh) halaman.</li>
            <li>Isi ulang formulir atau pilih kembali file dokumen sebelum menekan tombol kirim.</li>
        </ul>
    </div>
@endsection

@section('actions')
    @if (request()->is('admin') || request()->is('admin/*'))
        <a href="{{ url('/admin/dashboard') }}" class="btn-primary">Buka Dashboard Admin</a>
    @else
        <a href="{{ url('/pengajuan') }}" class="btn-primary">Buka Form Pengajuan</a>
        <a href="{{ url('/') }}" class="btn-secondary">Ke Beranda</a>
    @endif
@endsection

@section('note', 'Tidak ada data baru yang tersimpan dari pengiriman yang gagal ini.')
@extends('errors.layout')

@section('title', 'Halaman Tidak Ditemukan (404)')
@section('badge', 'HTTP 404 · Tidak Ditemukan')
@section('badge_class', 'badge-amber')
@section('heading', 'Halaman Tidak Ditemukan')
@section('message', 'Alamat yang Anda buka tidak tersedia, sudah dipindahkan, atau tautan yang digunakan tidak lengkap.')

@section('tips')
    <div class="tips">
        <strong>Hal yang dapat diperiksa:</strong>
        <ul>
            <li>Periksa kembali ejaan alamat halaman yang dibuka.</li>
            <li>Jika Anda membuka tautan privat laporan siswa, pastikan seluruh karakter tautan tersalin utuh.</li>
        </ul>
    </div>
@endsection

@section('actions')
    @if (request()->is('admin') || request()->is('admin/*'))
        <a href="{{ url('/admin/dashboard') }}" class="btn-primary">Kembali ke Dashboard Admin</a>
    @else
        <a href="{{ url('/') }}" class="btn-primary">Kembali ke Beranda</a>
        <a href="{{ url('/pengajuan') }}" class="btn-secondary">Kirim Laporan Baru</a>
    @endif
@endsection
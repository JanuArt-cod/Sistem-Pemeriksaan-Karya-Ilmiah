<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Ukuran File Terlalu Besar (413) — SIRAPI</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background-color: #f8fafc;
            color: #0f172a;
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            line-height: 1.5;
        }
        .card {
            width: 100%;
            max-width: 34rem;
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            padding: 2rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
        }
        .badge {
            display: inline-block;
            padding: 0.25rem 0.625rem;
            border-radius: 9999px;
            background-color: #fef3c7;
            border: 1px solid #fcd34d;
            color: #78350f;
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.02em;
        }
        h1 {
            margin: 1rem 0 0.5rem;
            font-size: 1.375rem;
            line-height: 1.3;
            color: #0f172a;
        }
        p {
            margin: 0 0 0.875rem;
            font-size: 0.9375rem;
            color: #475569;
        }
        .tips {
            margin: 1rem 0 1.5rem;
            padding: 0.875rem 1rem;
            border-radius: 0.5rem;
            background-color: #f1f5f9;
            border: 1px solid #e2e8f0;
            font-size: 0.875rem;
            color: #334155;
        }
        .tips ul {
            margin: 0.375rem 0 0;
            padding-left: 1.25rem;
        }
        .tips li { margin-bottom: 0.25rem; }
        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.625rem;
        }
        .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.625rem 1rem;
            border-radius: 0.5rem;
            background-color: #0f766e;
            color: #ffffff;
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 600;
        }
        .btn-primary:hover { background-color: #115e59; }
        .btn-primary:focus-visible {
            outline: 2px solid #0f766e;
            outline-offset: 2px;
        }
        .note {
            margin: 1rem 0 0;
            font-size: 0.75rem;
            color: #64748b;
        }
    </style>
</head>
<body>
    <main class="card" role="main" aria-labelledby="error-413-title">
        <span class="badge">HTTP 413 &middot; Ukuran Data Melebihi Batas</span>
        <h1 id="error-413-title">Ukuran File Terlalu Besar</h1>
        <p>
            File atau data yang Anda kirim melebihi batas unggahan server. Ukuran maksimum dokumen yang diterima sistem adalah <strong>{{ $maxFileMb ?? 20 }} MB</strong>.
        </p>

        <div class="tips">
            <strong>Saran sebelum mengunggah ulang:</strong>
            <ul>
                <li>Kompres gambar berukuran besar di dalam dokumen Word tanpa mengurangi keterbacaan.</li>
                @if (! ($isAdminArea ?? false))
                    <li>Pastikan file berformat <strong>.docx</strong> dan berukuran di bawah <strong>{{ $maxFileMb ?? 20 }} MB</strong>.</li>
                    <li>Jika Anda sedang mengunggah revisi melalui tautan privat, gunakan tombol <strong>Kembali</strong> pada browser agar tetap berada di halaman tautan privat Anda.</li>
                @else
                    <li>Pastikan file juknis berformat <strong>.pdf</strong> atau <strong>.docx</strong> dan berukuran di bawah <strong>{{ $maxFileMb ?? 20 }} MB</strong>.</li>
                @endif
            </ul>
        </div>

        <div class="actions">
            <a href="{{ $backHref ?? url('/pengajuan') }}" class="btn-primary">
                {{ $backLabel ?? 'Kembali ke Form Pengajuan' }}
            </a>
        </div>

        <p class="note">
            Tidak ada data atau dokumen baru yang tersimpan dari percobaan unggahan ini.
        </p>
    </main>
</body>
</html>
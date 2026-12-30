<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    @php
        $isAutomatic = $report->report_type === \App\Enums\PdfReportType::Automatic;
    @endphp
    <title>{{ $isAutomatic ? 'Laporan Pemeriksaan' : 'Catatan Tambahan Pembimbing' }} - {{ $submission->reference_number ?? ('Run #' . $run->run_number) }}</title>
    <style>
        @page {
            margin: 18mm 15mm 18mm 15mm;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 9pt;
            line-height: 1.42;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header-box {
            border-bottom: 2px solid #0f766e;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header-box-comment {
            border-bottom: 2px solid #1e3a8a;
        }
        .title {
            font-size: 13.5pt;
            font-weight: bold;
            color: #0f172a;
            margin: 0 0 3px 0;
        }
        .subtitle {
            font-size: 8.2pt;
            color: #475569;
            margin: 0;
        }
        table.meta-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 12px;
            font-size: 8.3pt;
        }
        table.meta-table td {
            padding: 4px 6px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            word-wrap: break-word;
        }
        table.meta-table td.label {
            width: 20%;
            background-color: #f1f5f9;
            font-weight: bold;
            color: #334155;
        }
        table.meta-table td.val {
            width: 30%;
        }
        table.summary-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 10px;
            text-align: center;
        }
        table.summary-table td {
            padding: 7px 5px;
            border: 1px solid #cbd5e1;
            font-size: 7.9pt;
            vertical-align: middle;
        }
        .sum-num {
            display: block;
            font-size: 12.5pt;
            font-weight: bold;
            margin-bottom: 2px;
        }
        .sum-red { background-color: #fef2f2; color: #991b1b; }
        .sum-yellow { background-color: #fffbeb; color: #92400e; }
        .sum-neutral { background-color: #f8fafc; color: #334155; }
        .sum-ai-warning { background-color: #fef3c7; color: #92400e; border-color: #f59e0b; }
        .sum-comment { background-color: #eff6ff; color: #1e3a8a; border-color: #93c5fd; }

        .rules-meta-bar {
            font-size: 8pt;
            color: #334155;
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            padding: 5px 8px;
            margin-bottom: 10px;
        }
        table.rules-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 12px;
            font-size: 7.9pt;
        }
        table.rules-table thead {
            display: table-header-group;
        }
        table.rules-table tr {
            page-break-inside: avoid;
        }
        table.rules-table th {
            background-color: #0f172a;
            color: #ffffff;
            font-weight: bold;
            text-align: left;
            padding: 5px 6px;
            border: 1px solid #0f172a;
        }
        table.rules-table td {
            padding: 4px 6px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            word-wrap: break-word;
        }
        table.rules-table tr.alt td {
            background-color: #f8fafc;
        }
        .col-rule-code { width: 12%; }
        .col-rule-title { width: 28%; }
        .col-rule-status { width: 19%; }
        .col-rule-summary { width: 41%; }

        .section-heading {
            font-size: 10.5pt;
            font-weight: bold;
            color: #0f172a;
            border-left: 4px solid #0f766e;
            padding-left: 8px;
            margin: 14px 0 7px 0;
        }
        .section-heading-ai {
            border-left-color: #d97706;
            color: #78350f;
        }
        .section-heading-comment {
            border-left-color: #1e3a8a;
        }
        .disclaimer-box {
            border: 1px solid #f59e0b;
            border-left: 4px solid #d97706;
            background-color: #fffbeb;
            padding: 7px 10px;
            font-size: 8.1pt;
            color: #78350f;
            margin-bottom: 10px;
        }
        .info-box-comment {
            border: 1px solid #bfdbfe;
            border-left: 4px solid #1e3a8a;
            background-color: #eff6ff;
            padding: 7px 10px;
            font-size: 8.2pt;
            color: #1e3a8a;
            margin-bottom: 10px;
        }
        .finding-card {
            border: 1px solid #cbd5e1;
            margin-bottom: 8px;
            padding: 7px 9px;
            page-break-inside: avoid;
        }
        .finding-red {
            border-left: 4px solid #dc2626;
            background-color: #fffafa;
        }
        .finding-yellow {
            border-left: 4px solid #d97706;
            background-color: #fffdf5;
        }
        .finding-neutral {
            border-left: 4px solid #64748b;
            background-color: #f8fafc;
        }
        .finding-ai-warning {
            border-color: #fcd34d;
            border-left: 4px solid #d97706;
            background-color: #fffdf5;
        }
        .finding-header {
            margin-bottom: 4px;
            font-size: 8.3pt;
            line-height: 1.5;
        }
        .badge {
            display: inline-block;
            padding: 1.5px 5px;
            font-size: 7.2pt;
            font-weight: bold;
            border-radius: 2px;
            margin-right: 3px;
            vertical-align: middle;
        }
        .badge-code { background-color: #0f172a; color: #ffffff; }
        .badge-red { background-color: #fee2e2; color: #991b1b; }
        .badge-yellow { background-color: #fef3c7; color: #92400e; }
        .badge-green { background-color: #d1fae5; color: #065f46; }
        .badge-neutral { background-color: #e2e8f0; color: #334155; }
        .badge-ai-warning { background-color: #fef3c7; color: #92400e; border: 1px solid #f59e0b; }
        .rule-label-inline {
            font-size: 7.8pt;
            color: #475569;
            font-weight: bold;
        }
        .loc-text {
            font-size: 7.9pt;
            color: #475569;
            margin-bottom: 3px;
            word-wrap: break-word;
        }
        .quote-box {
            padding: 4px 7px;
            margin: 4px 0;
            font-size: 8.2pt;
            border: 1px dashed #94a3b8;
            word-wrap: break-word;
        }
        .quote-red { background-color: #fee2e2; color: #7f1d1d; }
        .quote-yellow { background-color: #fef3c7; color: #78350f; }
        .quote-neutral { background-color: #f1f5f9; color: #1e293b; }
        .detail-row {
            margin: 2.5px 0;
            font-size: 8.3pt;
            word-wrap: break-word;
        }
        .comment-card {
            border: 1px solid #cbd5e1;
            border-left: 4px solid #1e3a8a;
            background-color: #f8fafc;
            padding: 8px 10px;
            margin-bottom: 9px;
            page-break-inside: avoid;
            font-size: 8.6pt;
            word-wrap: break-word;
        }
        .comment-body {
            margin-top: 4px;
            color: #0f172a;
            line-height: 1.48;
            word-wrap: break-word;
        }
        .empty-note {
            padding: 9px 10px;
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            font-size: 8.5pt;
            color: #475569;
        }
        .footer-note {
            margin-top: 14px;
            padding-top: 6px;
            border-top: 1px solid #cbd5e1;
            font-size: 7.4pt;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="header-box {{ $isAutomatic ? '' : 'header-box-comment' }}">
        <p class="title">
            {{ $isAutomatic ? 'Laporan Pemeriksaan Otomatis Awal' : 'Catatan Tambahan Pembimbing' }}
        </p>
        <p class="subtitle">
            Dokumen laporan terpisah &mdash; dokumen DOCX asli siswa tidak diubah.
            &bull; {{ $report->reportLabel() }} ({{ $report->report_type->label() }})
        </p>
    </div>

    <table class="meta-table">
        <tr>
            <td class="label">Nomor Referensi</td>
            <td class="val">{{ $submission->reference_number ?? '-' }}</td>
            <td class="label">Versi / Run</td>
            <td class="val">V{{ $version->version_number }} / Run #{{ $run->run_number }}</td>
        </tr>
        <tr>
            <td class="label">Nama Siswa</td>
            <td class="val">{{ $submission->student_name ?? '-' }}</td>
            <td class="label">Acuan Juknis</td>
            <td class="val">{{ $juknis?->version_number ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">File Sumber</td>
            <td class="val">{{ $version->source_filename }}</td>
            <td class="label">Waktu Terbit PDF</td>
            <td class="val">{{ ($report->generated_at ?? now())->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td>
        </tr>
    </table>

    @if ($isAutomatic)
        <table class="summary-table">
            <tr>
                <td class="sum-red" style="width: 25%;">
                    <span class="sum-num">{{ $counts['red'] }}</span>
                    Wajib Diperbaiki (Merah)
                </td>
                <td class="sum-yellow" style="width: 25%;">
                    <span class="sum-num">{{ $counts['yellow'] }}</span>
                    Perlu Diperhatikan (Kuning)
                </td>
                <td class="sum-neutral" style="width: 25%;">
                    <span class="sum-num">{{ $counts['neutral'] }}</span>
                    Catatan Informasi
                </td>
                <td class="sum-ai-warning" style="width: 25%;">
                    <span class="sum-num">{{ $counts['ai'] }}</span>
                    Indikasi AI (Verifikasi)
                </td>
            </tr>
        </table>

        @if ($ruleResults->isNotEmpty())
            <div class="section-heading">1. Ringkasan Status Aturan Juknis</div>
            <div class="rules-meta-bar">
                <strong>Total Aturan Dievaluasi:</strong> {{ $counts['rules_total'] }}
                &bull; <strong>Lulus:</strong> {{ $counts['rules_passed'] }}
                &bull; <strong>Temuan:</strong> {{ $counts['rules_finding'] }}
                &bull; <strong>Perlu Verifikasi Pembimbing:</strong> {{ $counts['rules_review'] }}
                @if ($counts['rules_other'] > 0)
                    &bull; <strong>Lainnya:</strong> {{ $counts['rules_other'] }}
                @endif
            </div>
            <table class="rules-table">
                <thead>
                    <tr>
                        <th class="col-rule-code">Kode</th>
                        <th class="col-rule-title">Aturan Pemeriksaan</th>
                        <th class="col-rule-status">Status</th>
                        <th class="col-rule-summary">Ringkasan Hasil</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($ruleResults as $idx => $ruleResult)
                        @php
                            $status = $ruleResult->result_status;
                            $statusBadgeClass = match ($status) {
                                \App\Enums\InspectionRuleResultStatus::Passed => 'badge-green',
                                \App\Enums\InspectionRuleResultStatus::Finding => 'badge-red',
                                \App\Enums\InspectionRuleResultStatus::NeedsHumanReview => 'badge-ai-warning',
                                \App\Enums\InspectionRuleResultStatus::Error => 'badge-red',
                                default => 'badge-neutral',
                            };
                        @endphp
                        <tr class="{{ $idx % 2 === 1 ? 'alt' : '' }}">
                            <td><strong>{{ $ruleResult->inspectionRule?->rule_code ?? '-' }}</strong></td>
                            <td>{{ $ruleResult->inspectionRule?->title ?? '-' }}</td>
                            <td>
                                <span class="badge {{ $statusBadgeClass }}">
                                    {{ $status?->label() ?? '-' }}
                                </span>
                            </td>
                            <td>{{ $ruleResult->result_summary ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <div class="section-heading">
            {{ $ruleResults->isNotEmpty() ? '2.' : '1.' }} Daftar Temuan Pemeriksaan Terkonfirmasi ({{ $regularFindings->count() }})
        </div>

        @forelse ($regularFindings as $finding)
            @php
                $tone = $finding->highlightTone();
                $cardClass = match ($tone) {
                    'red' => 'finding-red',
                    'yellow' => 'finding-yellow',
                    default => 'finding-neutral',
                };
                $badgeClass = match ($tone) {
                    'red' => 'badge-red',
                    'yellow' => 'badge-yellow',
                    default => 'badge-neutral',
                };
                $quoteClass = match ($tone) {
                    'red' => 'quote-red',
                    'yellow' => 'quote-yellow',
                    default => 'quote-neutral',
                };
                $toneLabel = match ($tone) {
                    'red' => 'Wajib Diperbaiki',
                    'yellow' => 'Perlu Diperhatikan',
                    default => 'Informasi',
                };
                $ruleCode = $finding->metadata['rule_code'] ?? null;
                $ruleTitle = $finding->metadata['rule_title'] ?? ($ruleCode ? ($ruleTitlesByCode[$ruleCode] ?? null) : null);
                $contextParts = array_values(array_filter([
                    $finding->section_title,
                    $finding->subsection_title,
                ], static fn (?string $p): bool => $p !== null && trim($p) !== ''));
            @endphp
            <div class="finding-card {{ $cardClass }}">
                <div class="finding-header">
                    <span class="badge badge-code">{{ $finding->finding_code }}</span>
                    <span class="badge {{ $badgeClass }}">{{ $toneLabel }}</span>
                    <span class="badge badge-neutral">{{ $finding->category->label() }}</span>
                    @if ($ruleCode || $ruleTitle)
                        <span class="rule-label-inline">
                            {{ trim(($ruleCode ?? '') . ($ruleCode && $ruleTitle ? ' · ' : '') . ($ruleTitle ?? '')) }}
                        </span>
                    @endif
                </div>
                <div class="loc-text">
                    <strong>Lokasi:</strong> {{ $finding->locationLabel() }}
                    @if ($contextParts !== [])
                        ({{ implode(' — ', $contextParts) }})
                    @endif
                    @if ($finding->page_number !== null)
                        &bull; Halaman {{ $finding->page_number }}
                    @endif
                </div>
                @if ($finding->quote_text)
                    <div class="quote-box {{ $quoteClass }}">
                        "{{ $finding->quote_text }}"
                    </div>
                @endif
                <div class="detail-row">
                    <strong>Penjelasan:</strong> {{ $finding->explanation }}
                </div>
                @if ($finding->suggestion)
                    <div class="detail-row">
                        <strong>Saran Perbaikan:</strong> {{ $finding->suggestion }}
                    </div>
                @endif
            </div>
        @empty
            <div class="empty-note">
                Tidak ada temuan pemeriksaan terkonfirmasi pada proses pemeriksaan ini.
            </div>
        @endforelse

        @if ($aiFindings->isNotEmpty())
            <div class="section-heading section-heading-ai">
                {{ $ruleResults->isNotEmpty() ? '3.' : '2.' }} Indikasi AI &mdash; Heuristik Terbatas ({{ $aiFindings->count() }})
            </div>
            <div class="disclaimer-box">
                <strong>Catatan Penting (Perlu Verifikasi):</strong> Bagian ini memuat sinyal heuristik otomatis yang bersifat terbatas
                (seperti pola pengulangan frasa atau struktur teks tertentu). Catatan di bawah ini bersifat <strong>netral</strong> &mdash;
                <strong>bukan bukti pasti</strong> maupun tuduhan penggunaan AI, melainkan bahan diskusi dan verifikasi pembimbing bersama siswa.
            </div>

            @foreach ($aiFindings as $finding)
                @php
                    $ruleCode = $finding->metadata['rule_code'] ?? null;
                    $ruleTitle = $finding->metadata['rule_title'] ?? ($ruleCode ? ($ruleTitlesByCode[$ruleCode] ?? null) : null);
                    $contextParts = array_values(array_filter([
                        $finding->section_title,
                        $finding->subsection_title,
                    ], static fn (?string $p): bool => $p !== null && trim($p) !== ''));
                @endphp
                <div class="finding-card finding-ai-warning">
                    <div class="finding-header">
                        <span class="badge badge-code">{{ $finding->finding_code }}</span>
                        <span class="badge badge-ai-warning">Indikasi AI &mdash; Perlu Verifikasi</span>
                        @if ($ruleCode || $ruleTitle)
                            <span class="rule-label-inline">
                                {{ trim(($ruleCode ?? '') . ($ruleCode && $ruleTitle ? ' · ' : '') . ($ruleTitle ?? '')) }}
                            </span>
                        @endif
                    </div>
                    <div class="loc-text">
                        <strong>Lokasi:</strong> {{ $finding->locationLabel() }}
                        @if ($contextParts !== [])
                            ({{ implode(' — ', $contextParts) }})
                        @endif
                        @if ($finding->page_number !== null)
                            &bull; Halaman {{ $finding->page_number }}
                        @endif
                    </div>
                    @if ($finding->quote_text)
                        <div class="quote-box quote-yellow">
                            "{{ $finding->quote_text }}"
                        </div>
                    @endif
                    <div class="detail-row">
                        <strong>Catatan:</strong> {{ $finding->explanation }}
                    </div>
                    @if ($finding->suggestion)
                        <div class="detail-row">
                            <strong>Tindak Lanjut:</strong> {{ $finding->suggestion }}
                        </div>
                    @endif
                </div>
            @endforeach
        @endif

        <div class="footer-note">
            Dihasilkan otomatis oleh Sistem Revisi Laporan PKL &bull; Engine: {{ $run->engine_version }} &bull;
            Nomor halaman dokumen DOCX siswa pada setiap temuan hanya ditampilkan apabila tersedia sumber halaman yang akurat.
        </div>
    @else
        <table class="summary-table">
            <tr>
                <td class="sum-comment" style="width: 35%;">
                    <span class="sum-num">{{ $counts['comments'] }}</span>
                    Komentar Pembimbing
                </td>
                <td class="sum-neutral" style="width: 65%; text-align: left; padding: 7px 10px;">
                    <strong>Cakupan Dokumen:</strong> Khusus komentar &amp; arahan pembimbing.<br>
                    Ringkasan aturan juknis, temuan pemeriksaan otomatis, dan indikasi AI tercantum pada <strong>PDF Otomatis Awal</strong>.
                </td>
            </tr>
        </table>

        <div class="section-heading section-heading-comment">Komentar &amp; Arahan Pembimbing</div>
        <div class="info-box-comment">
            Dokumen ini merupakan lampiran tambahan yang dipilih oleh pembimbing untuk versi <strong>V{{ $version->version_number }}</strong>
            tanpa menimpa PDF Otomatis Awal sebelumnya.
        </div>

        @forelse ($comments as $comment)
            <div class="comment-card">
                <div class="loc-text">
                    <span class="badge badge-code">{{ $comment->comment_type->label() }}</span>
                    @if ($comment->finding)
                        <strong>Terkait {{ $comment->finding->finding_code }}</strong> ({{ $comment->finding->locationLabel() }})
                    @endif
                    @if ($comment->created_at)
                        &bull; {{ $comment->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                    @endif
                </div>
                <div class="comment-body">{!! nl2br(e($comment->comment_text)) !!}</div>
            </div>
        @empty
            <div class="empty-note">
                Tidak ada komentar pembimbing yang disertakan pada laporan tambahan ini.
            </div>
        @endforelse

        <div class="footer-note">
            Diterbitkan melalui Sistem Revisi Laporan PKL &bull; Lampiran Komentar Pembimbing ({{ $report->reportLabel() }}).
        </div>
    @endif
</body>
</html>
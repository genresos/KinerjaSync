<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance Sync Monitoring - {{ config('app.name', 'KinerjaSync') }}</title>
    <style>
        :root {
            --bg: #f4f6f8;
            --card: #ffffff;
            --text: #1f2937;
            --muted: #6b7280;
            --border: #e5e7eb;
            --primary: #28a745;
            --primary-hover: #218838;
            --success-bg: #dcfce7;
            --success-text: #166534;
            --failed-bg: #fee2e2;
            --failed-text: #991b1b;
            --processing-bg: #fef3c7;
            --processing-text: #92400e;
            --notice-bg: #eff6ff;
            --notice-border: #bfdbfe;
            --notice-text: #1e40af;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 24px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: var(--bg);
            color: var(--text);
            line-height: 1.5;
        }

        .container {
            max-width: 1280px;
            margin: 0 auto;
        }

        .header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
        }

        .header h1 {
            margin: 0;
            font-size: 24px;
            font-weight: 700;
            color: var(--text);
        }

        .header p {
            margin: 4px 0 0;
            font-size: 14px;
            color: var(--muted);
        }

        .notice {
            background: var(--notice-bg);
            border: 1px solid var(--notice-border);
            color: var(--notice-text);
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 20px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }

        .summary-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 16px 20px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
        }

        .summary-label {
            font-size: 13px;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }

        .summary-value {
            margin-top: 8px;
            font-size: 28px;
            font-weight: 700;
        }

        .summary-value.success { color: var(--success-text); }
        .summary-value.failed { color: var(--failed-text); }
        .summary-value.processing { color: var(--processing-text); }

        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 8px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
            margin-bottom: 20px;
        }

        .filter-form {
            padding: 16px 20px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            align-items: end;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 6px;
            color: var(--text);
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 8px 10px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 14px;
            background: #fff;
            color: var(--text);
        }

        .filter-actions {
            display: flex;
            gap: 8px;
        }

        .btn {
            display: inline-block;
            padding: 9px 16px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
            text-align: center;
        }

        .btn-primary {
            background-color: var(--primary);
            color: #fff;
        }

        .btn-primary:hover {
            background-color: var(--primary-hover);
        }

        .btn-secondary {
            background-color: #fff;
            color: var(--text);
            border-color: #d1d5db;
        }

        .btn-secondary:hover {
            background-color: #f9fafb;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        thead th {
            text-align: left;
            padding: 12px 14px;
            background-color: #f9fafb;
            border-bottom: 1px solid var(--border);
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: var(--muted);
            white-space: nowrap;
        }

        tbody td {
            padding: 12px 14px;
            border-bottom: 1px solid var(--border);
            vertical-align: top;
        }

        tbody tr:hover {
            background-color: #f9fafb;
        }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.02em;
        }

        .badge-success {
            background-color: var(--success-bg);
            color: var(--success-text);
        }

        .badge-failed {
            background-color: var(--failed-bg);
            color: var(--failed-text);
        }

        .badge-processing {
            background-color: var(--processing-bg);
            color: var(--processing-text);
        }

        .remark-cell {
            max-width: 360px;
            word-break: break-word;
            color: #374151;
        }

        .remark-details summary {
            cursor: pointer;
            color: #2563eb;
            font-size: 12px;
            margin-top: 4px;
        }

        .empty-state {
            text-align: center;
            padding: 40px 16px;
            color: var(--muted);
        }

        .pagination-bar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 14px 20px;
            font-size: 14px;
            color: var(--muted);
        }

        .pagination-links {
            display: flex;
            gap: 6px;
            align-items: center;
        }

        .page-link {
            padding: 6px 12px;
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--text);
            text-decoration: none;
            background: #fff;
            font-size: 13px;
        }

        .page-link:hover {
            background: #f3f4f6;
        }

        .page-link.disabled {
            color: #9ca3af;
            pointer-events: none;
            background: #f9fafb;
        }

        .page-link.active {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
            font-weight: 700;
        }

        .error-box {
            background: var(--failed-bg);
            color: var(--failed-text);
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 16px;
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h1>Attendance Sync Monitoring</h1>
                <p>Pemantauan status dan keterangan hasil sinkronisasi data absensi ke Kinerja.</p>
            </div>
        </div>

        @if (! $usesMonitorTable)
            <div class="notice">
                Tabel monitoring baru (<code>attendance_sync_monitors</code>) belum dimigrasi. Menampilkan data read-only dari <code>sync_history</code>.
            </div>
        @endif

        @if ($errors->any())
            <div class="error-box">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="summary-grid">
            <div class="summary-card">
                <div class="summary-label">Total Success</div>
                <div class="summary-value success">{{ number_format($summary['success']) }}</div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Total Failed</div>
                <div class="summary-value failed">{{ number_format($summary['failed']) }}</div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Total Processing</div>
                <div class="summary-value processing">{{ number_format($summary['processing']) }}</div>
            </div>
            <div class="summary-card">
                <div class="summary-label">Total Records</div>
                <div class="summary-value">{{ number_format($summary['total']) }}</div>
            </div>
        </div>

        <div class="card">
            <form method="GET" action="{{ route('monitoring.attendance-sync.index') }}" class="filter-form">
                <div class="form-group">
                    <label for="date_from">Tanggal Mulai</label>
                    <input type="date" id="date_from" name="date_from" value="{{ $filters['date_from'] }}">
                </div>

                <div class="form-group">
                    <label for="date_to">Tanggal Akhir</label>
                    <input type="date" id="date_to" name="date_to" value="{{ $filters['date_to'] }}">
                </div>

                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status">
                        <option value="">Semua Status</option>
                        @foreach ($statuses as $statusOption)
                            <option value="{{ $statusOption }}" @selected($filters['status'] === $statusOption)>
                                {{ $statusOption }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <label for="search">Cari Employee ID / Nama</label>
                    <input
                        type="text"
                        id="search"
                        name="search"
                        placeholder="Masukkan Employee ID atau nama..."
                        value="{{ $filters['search'] }}"
                    >
                </div>

                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="{{ route('monitoring.attendance-sync.index') }}" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>

        <div class="card">
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Employee ID</th>
                            <th>Nama Karyawan</th>
                            <th>Waktu Absen</th>
                            <th>Status</th>
                            <th>Remark</th>
                            <th>Sync Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($records as $record)
                            @php
                                $statusUpper = strtoupper((string) $record->status);
                                $badgeClass = match ($statusUpper) {
                                    'SUCCESS' => 'badge-success',
                                    'FAILED' => 'badge-failed',
                                    default => 'badge-processing',
                                };
                                $remarkText = (string) ($record->remark ?? '-');
                                $isLongRemark = mb_strlen($remarkText) > 90;
                            @endphp
                            <tr>
                                <td style="white-space: nowrap;">
                                    {{ $record->attendance_date ? $record->attendance_date->format('Y-m-d') : ($record->event_time ? $record->event_time->format('Y-m-d') : '-') }}
                                </td>
                                <td style="white-space: nowrap;">{{ $record->emp_id ?? '-' }}</td>
                                <td>{{ $record->emp_name ?: '-' }}</td>
                                <td style="white-space: nowrap;">
                                    {{ $record->event_time ? $record->event_time->format('H:i:s') : '-' }}
                                </td>
                                <td style="white-space: nowrap;">
                                    <span class="badge {{ $badgeClass }}">{{ $statusUpper }}</span>
                                </td>
                                <td class="remark-cell">
                                    @if ($isLongRemark)
                                        {{ mb_substr($remarkText, 0, 90) }}...
                                        <details class="remark-details">
                                            <summary>Lihat detail remark</summary>
                                            <div style="margin-top: 6px;">{{ $remarkText }}</div>
                                        </details>
                                    @else
                                        {{ $remarkText }}
                                    @endif
                                </td>
                                <td style="white-space: nowrap;">
                                    {{ $record->synced_at ? $record->synced_at->format('Y-m-d H:i:s') : '-' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="empty-state">
                                    Tidak ada data monitoring sinkronisasi absensi yang sesuai filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($records->total() > 0)
                <div class="pagination-bar">
                    <div>
                        Menampilkan {{ $records->firstItem() }} - {{ $records->lastItem() }} dari {{ number_format($records->total()) }} data
                    </div>

                    @if ($records->hasPages())
                        <div class="pagination-links">
                            @if ($records->onFirstPage())
                                <span class="page-link disabled">&laquo; Prev</span>
                            @else
                                <a class="page-link" href="{{ $records->previousPageUrl() }}">&laquo; Prev</a>
                            @endif

                            <span class="page-link active">
                                {{ $records->currentPage() }} / {{ $records->lastPage() }}
                            </span>

                            @if ($records->hasMorePages())
                                <a class="page-link" href="{{ $records->nextPageUrl() }}">Next &raquo;</a>
                            @else
                                <span class="page-link disabled">Next &raquo;</span>
                            @endif
                        </div>
                    @endif
                </div>
            @endif
        </div>
    </div>
</body>
</html>

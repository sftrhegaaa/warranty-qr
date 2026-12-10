@extends('admin.layouts.app')

@section('title', 'Dashboard')

@section('content')
<style>
    .viz-root {
        --surface-1: #ffffff;
        --text-primary: #191919;
        --text-secondary: #666666;
        --grid: #e9ecef;
        --series-1: #257de0;
        --track: #eef2f6;
    }
    .viz-root .kpi-label { color: var(--text-secondary); font-size: .85rem; }
    .viz-root .kpi-value { color: var(--text-primary); font-size: 1.9rem; font-weight: 600; line-height: 1.2; }
    .viz-root .kpi-sub { color: var(--text-secondary); font-size: .8rem; }
    .viz-root .rank-row { display: grid; grid-template-columns: minmax(0, 1fr) 48px; gap: 2px 12px; margin-bottom: 10px; }
    .viz-root .rank-name { color: var(--text-primary); font-size: .875rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .viz-root .rank-value { color: var(--text-primary); font-size: .875rem; font-weight: 600; text-align: right; grid-row: span 2; align-self: end; }
    .viz-root .rank-track { height: 8px; background: var(--track); border-radius: 4px; }
    .viz-root .rank-bar { height: 8px; background: var(--series-1); border-radius: 4px; min-width: 4px; }
    .viz-root .card-title-sm { font-size: 1rem; font-weight: 600; margin: 0; }
    .viz-root .card-note { color: var(--text-secondary); font-size: .8rem; }
</style>

<div class="viz-root">

    {{-- HEADER + FILTER PERIODE --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="mb-0">Dashboard Customer</h4>
            <div class="card-note">Customer yang sudah scan QR &amp; registrasi garansi · {{ $period === 'all' ? 'semua waktu' : $periodLabel . ' terakhir' }}</div>
        </div>
        <div class="btn-group" role="group" aria-label="Periode">
            @foreach ($periods as $key => [$label])
                <a href="{{ route('dashboard', ['period' => $key]) }}"
                   class="btn btn-sm {{ $period === (string) $key ? 'btn-dark' : 'btn-outline-secondary' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- KPI --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="kpi-label">Registrasi garansi</div>
                <div class="kpi-value">{{ number_format($kpi['total']) }}</div>
                <div class="kpi-sub">{{ $period === 'all' ? 'semua waktu' : $periodLabel . ' terakhir' }}</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="kpi-label">Garansi aktif</div>
                <div class="kpi-value">{{ number_format($kpi['aktif']) }}</div>
                <div class="kpi-sub"><span class="badge bg-success">ACTIVE</span> dari registrasi periode ini</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="kpi-label">Garansi expired</div>
                <div class="kpi-value">{{ number_format($kpi['expired']) }}</div>
                <div class="kpi-sub"><span class="badge bg-danger">EXPIRED</span> dari registrasi periode ini</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card shadow-sm h-100"><div class="card-body">
                <div class="kpi-label">QR sudah di-scan</div>
                <div class="kpi-value">{{ $kpi['qr_persen'] }}%</div>
                <div class="kpi-sub">{{ number_format($kpi['qr_terpakai']) }} dari {{ number_format($kpi['total_qr']) }} QR · semua waktu</div>
            </div></div>
        </div>
    </div>

    {{-- TREN REGISTRASI --}}
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-baseline mb-3">
                <h6 class="card-title-sm">Registrasi per {{ $trend['unit'] }}</h6>
                <span class="card-note">Arahkan kursor ke batang untuk melihat jumlah</span>
            </div>
            @if ($kpi['total'] === 0)
                <div class="text-center text-muted py-5">Belum ada registrasi di periode ini.</div>
            @else
                <div style="position: relative; height: 280px;">
                    <canvas id="trendChart" aria-label="Grafik registrasi garansi per {{ $trend['unit'] }}" role="img"></canvas>
                </div>
            @endif
        </div>
    </div>

    {{-- PERINGKAT --}}
    @php
        $rankCards = [
            ['Produk paling banyak diregistrasi', $topProduk],
            ['Asal negara', $topNegara],
            ['Provinsi (customer Indonesia)', $topProvinsi],
            ['Kelompok usia', $usia],
        ];
    @endphp
    <div class="row g-3 mb-4">
        @foreach ($rankCards as [$title, $rows])
            <div class="col-12 col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-body">
                        <h6 class="card-title-sm mb-3">{{ $title }}</h6>
                        @if ($rows->sum() === 0)
                            <div class="text-muted small">Belum ada data.</div>
                        @else
                            @php $max = max($rows->max(), 1); @endphp
                            @foreach ($rows as $name => $count)
                                <div class="rank-row" title="{{ $name }}: {{ number_format($count) }} registrasi">
                                    <div class="rank-name">{{ $name }}</div>
                                    <div class="rank-value">{{ number_format($count) }}</div>
                                    <div class="rank-track">
                                        @if ($count > 0)
                                            <div class="rank-bar" style="width: {{ $count / $max * 100 }}%"></div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- REGISTRASI TERBARU --}}
    <div class="card shadow-sm">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-baseline mb-3">
                <h6 class="card-title-sm">Registrasi terbaru</h6>
                <a href="{{ route('admin.warranty.index') }}" class="small">Lihat semua &rarr;</a>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Nama</th>
                            <th>Email</th>
                            <th>Produk</th>
                            <th>Kode Barang</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($terbaru as $w)
                            <tr>
                                <td class="text-nowrap">{{ $w->created_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $w->nama }}</td>
                                <td>{{ $w->email }}</td>
                                <td>{{ $w->produk->nama_produk ?? '-' }}</td>
                                <td class="small">{{ $w->produk->kode_barang ?? '-' }}</td>
                                <td>
                                    @if ($w->isActive())
                                        <span class="badge bg-success">ACTIVE</span>
                                    @else
                                        <span class="badge bg-danger">EXPIRED</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada registrasi di periode ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
@endsection

@push('scripts')
@if ($kpi['total'] > 0)
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
    const css = getComputedStyle(document.querySelector('.viz-root'));
    const color = (name) => css.getPropertyValue(name).trim();
    const unit = @json($trend['unit']);

    new Chart(document.getElementById('trendChart'), {
        type: 'bar',
        data: {
            labels: @json($trend['labels']),
            datasets: [{
                label: 'Registrasi',
                data: @json($trend['values']),
                backgroundColor: color('--series-1'),
                borderRadius: { topLeft: 4, topRight: 4 },
                borderSkipped: 'bottom',
                maxBarThickness: 28,
            }]
        },
        options: {
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    displayColors: false,
                    callbacks: { label: (ctx) => ctx.parsed.y + ' registrasi' }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: { color: color('--text-secondary'), maxRotation: 0, autoSkipPadding: 12 }
                },
                y: {
                    beginAtZero: true,
                    border: { display: false },
                    grid: { color: color('--grid') },
                    ticks: { color: color('--text-secondary'), precision: 0 }
                }
            }
        }
    });
})();
</script>
@endif
@endpush

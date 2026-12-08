@extends('layouts/main')

@php
    use App\Models\TiketPemeliharaan as Tiket;

    $warnaStatus = [
        Tiket::MENUNGGU_TSA => 'bg-warning text-dark',
        Tiket::DIJADWALKAN => 'bg-info text-dark',
        Tiket::DIKERJAKAN => 'bg-primary',
        Tiket::MENUNGGU_KONFIRMASI => 'bg-secondary',
        Tiket::SELESAI => 'bg-success',
    ];
@endphp

@section('container')
    <div id="app">
        <div id="main">
            <div class="page-heading">
                <h3>{{ $judul }}</h3>
                <p class="text-muted mb-0">Isi ulang, penggantian, dan perbaikan unit yang diserahkan klien ke PT TSA.</p>
            </div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="/home">Dashboard</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $judul }}</li>
                </ol>
            </nav>

            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            <div class="row g-3 mb-3">
                @foreach ([Tiket::MENUNGGU_TSA => 'Tiket baru', Tiket::DIJADWALKAN => 'Dijadwalkan', Tiket::DIKERJAKAN => 'Sedang dikerjakan', Tiket::MENUNGGU_KONFIRMASI => 'Menunggu konfirmasi klien'] as $status => $label)
                    <div class="col-6 col-lg-3">
                        <div class="card shadow-sm mb-0">
                            <div class="card-body py-3">
                                <div class="text-muted small">{{ $label }}</div>
                                <div class="fs-3 fw-bold">{{ $jumlah[$status] ?? 0 }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <section class="section">
                <div class="card shadow">
                    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                        <h4 class="card-title mb-0">Daftar Tiket</h4>
                        <div class="btn-group" role="group" aria-label="Filter status">
                            @foreach ($daftarFilter as $kunci => $label)
                                <a href="{{ route('supervisor.tiket.index', ['status' => $kunci]) }}"
                                    class="btn btn-sm {{ $filter === $kunci ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }}</a>
                            @endforeach
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover align-middle" width="100%">
                                <thead>
                                    <tr class="text-center">
                                        <th>Nomor</th>
                                        <th>Perusahaan</th>
                                        <th>Unit</th>
                                        <th>Jenis</th>
                                        <th>Status</th>
                                        <th>Catatan</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($tiket as $t)
                                        <tr>
                                            <td class="text-nowrap">
                                                <div class="fw-semibold">{{ $t->nomor }}</div>
                                                <div class="small text-muted">Dibuat {{ $t->created_at?->format('d M Y') }}</div>
                                            </td>
                                            <td>
                                                <div class="fw-semibold">{{ $t->barang?->perusahaan?->nama_instansi ?? '-' }}</div>
                                                <div class="small text-muted">{{ $t->barang?->perusahaan?->lokasi_instansi }}</div>
                                                @if ($t->barang?->perusahaan?->no_hp)
                                                    <div class="small text-muted">{{ $t->barang->perusahaan->nama_kontak }} · {{ $t->barang->perusahaan->no_hp }}</div>
                                                @endif
                                            </td>
                                            <td>
                                                <div class="fw-semibold">{{ $t->id_qr }}</div>
                                                <div class="small text-muted">{{ $t->barang?->nama_barang }}</div>
                                                <div class="small text-muted"><i class="bi bi-geo-alt"></i> {{ $t->barang?->lokasi ?? '-' }}</div>
                                            </td>
                                            <td class="text-center">{{ $t->jenis }}</td>
                                            <td class="text-center">
                                                <span class="badge {{ $warnaStatus[$t->status] ?? 'bg-secondary' }}">{{ $t->status }}</span>
                                                @if ($t->menungguPembatalan())
                                                    <div><span class="badge bg-danger mt-1">Klien minta batal</span></div>
                                                @endif
                                                @if ($t->tanggal_jadwal)
                                                    <div class="small text-muted mt-1">Jadwal {{ $t->tanggal_jadwal->format('d M Y') }}</div>
                                                @endif
                                                @if ($t->tanggal_kedaluwarsa)
                                                    <div class="small text-muted">Kedaluwarsa {{ $t->tanggal_kedaluwarsa->format('d M Y') }}</div>
                                                @endif
                                            </td>
                                            <td class="small">
                                                @if ($t->menungguPembatalan())
                                                    <div class="text-danger"><strong>Alasan minta batal:</strong> {{ $t->permintaan_batal }}</div>
                                                @endif
                                                @if ($t->alasan_ke_tsa)
                                                    <div><strong>Alasan diserahkan ke TSA:</strong> {{ $t->alasan_ke_tsa }}</div>
                                                @endif
                                                @if ($t->catatan_komplain)
                                                    <div class="text-danger"><strong>Komplain klien:</strong> {{ $t->catatan_komplain }}</div>
                                                @endif
                                                <div>{{ $t->catatan_laporan ?? '-' }}</div>
                                                @if ($t->foto_bukti)
                                                    <a href="{{ storage_url($t->foto_bukti) }}" target="_blank" rel="noopener">Foto bukti</a>
                                                @endif
                                            </td>
                                            <td class="text-center text-nowrap">
                                                @if ($t->menungguPembatalan())
                                                    <form method="POST" action="{{ route('supervisor.tiket.setujui-batal', $t->id) }}" class="d-inline"
                                                        onsubmit="return confirm('Setujui klien mengerjakan {{ $t->nomor }} sendiri?')">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-outline-success mb-1">
                                                            <i class="bi bi-check-lg"></i> Setujui Batal
                                                        </button>
                                                    </form>
                                                    <button type="button" class="btn btn-sm btn-outline-danger mb-1 btnTolakBatal"
                                                        data-action="{{ route('supervisor.tiket.tolak-batal', $t->id) }}"
                                                        data-nomor="{{ $t->nomor }}">
                                                        <i class="bi bi-x-lg"></i> Tolak Batal
                                                    </button>
                                                @elseif (in_array($t->status, [Tiket::MENUNGGU_TSA, Tiket::DIJADWALKAN], true))
                                                    <button type="button" class="btn btn-sm btn-outline-primary mb-1 btnJadwal"
                                                        data-action="{{ route('supervisor.tiket.jadwal', $t->id) }}"
                                                        data-nomor="{{ $t->nomor }}"
                                                        data-tanggal="{{ $t->tanggal_jadwal?->toDateString() }}">
                                                        <i class="bi bi-calendar-event"></i> Jadwalkan
                                                    </button>
                                                    <form method="POST" action="{{ route('supervisor.tiket.mulai', $t->id) }}" class="d-inline"
                                                        onsubmit="return confirm('Mulai mengerjakan tiket {{ $t->nomor }}?')">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-primary mb-1">
                                                            <i class="bi bi-play-fill"></i> Mulai
                                                        </button>
                                                    </form>
                                                @elseif ($t->status === Tiket::DIKERJAKAN)
                                                    <button type="button" class="btn btn-sm btn-success btnSelesai"
                                                        data-action="{{ route('supervisor.tiket.selesai', $t->id) }}"
                                                        data-nomor="{{ $t->nomor }}"
                                                        data-isi-ulang="{{ $t->jenis === Tiket::ISI_ULANG ? '1' : '0' }}">
                                                        <i class="bi bi-check2-circle"></i> Selesai
                                                    </button>
                                                @else
                                                    <span class="text-muted small">-</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-center text-muted">Tidak ada tiket.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <div class="modal fade" id="modalJadwal" tabindex="-1" aria-labelledby="modalJadwalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content" id="formJadwal">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="modalJadwalLabel">Jadwalkan Tiket</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label for="tanggal_jadwal" class="form-label">Tanggal pengerjaan</label>
                    <input type="date" class="form-control" id="tanggal_jadwal" name="tanggal_jadwal" min="{{ now()->toDateString() }}" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Jadwal</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="modalTolakBatal" tabindex="-1" aria-labelledby="modalTolakBatalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" class="modal-content" id="formTolakBatal">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTolakBatalLabel">Tolak Pembatalan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <label for="catatanTolak" class="form-label">Alasan tetap dikerjakan TSA</label>
                    <textarea class="form-control" id="catatanTolak" name="catatan" rows="3" maxlength="500" required></textarea>
                    <div class="form-text">Alasan ini dikirim ke klien.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger">Tolak Pembatalan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="modalSelesai" tabindex="-1" aria-labelledby="modalSelesaiLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" enctype="multipart/form-data" class="modal-content" id="formSelesai">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="modalSelesaiLabel">Selesaikan Tiket</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="foto" class="form-label">Foto bukti</label>
                        <input type="file" class="form-control" id="foto" name="foto" accept="image/*" required>
                    </div>
                    <div class="row g-2 mb-3" id="grupTanggal">
                        <div class="col-6">
                            <label for="tanggal_isi_ulang" class="form-label">Tanggal isi ulang</label>
                            <input type="date" class="form-control" id="tanggal_isi_ulang" name="tanggal_isi_ulang" max="{{ now()->toDateString() }}">
                        </div>
                        <div class="col-6">
                            <label for="tanggal_kedaluwarsa" class="form-label">Tanggal kedaluwarsa</label>
                            <input type="date" class="form-control" id="tanggal_kedaluwarsa" name="tanggal_kedaluwarsa">
                        </div>
                        <div class="form-text" id="infoTanggal"></div>
                    </div>
                    <label for="catatan" class="form-label">Catatan</label>
                    <textarea class="form-control" id="catatan" name="catatan" rows="3" maxlength="500"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success">Tandai Selesai</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.querySelectorAll('.btnJadwal').forEach(function (tombol) {
            tombol.addEventListener('click', function () {
                const form = document.getElementById('formJadwal');
                form.action = tombol.dataset.action;
                form.querySelector('#modalJadwalLabel').textContent = 'Jadwalkan ' + tombol.dataset.nomor;
                form.querySelector('#tanggal_jadwal').value = tombol.dataset.tanggal || '';
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalJadwal')).show();
            });
        });

        document.querySelectorAll('.btnTolakBatal').forEach(function (tombol) {
            tombol.addEventListener('click', function () {
                const form = document.getElementById('formTolakBatal');
                form.reset();
                form.action = tombol.dataset.action;
                form.querySelector('#modalTolakBatalLabel').textContent = 'Tolak pembatalan ' + tombol.dataset.nomor;
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTolakBatal')).show();
            });
        });

        document.querySelectorAll('.btnSelesai').forEach(function (tombol) {
            tombol.addEventListener('click', function () {
                const form = document.getElementById('formSelesai');
                const isiUlang = tombol.dataset.isiUlang === '1';
                form.reset();
                form.action = tombol.dataset.action;
                form.querySelector('#modalSelesaiLabel').textContent = 'Selesaikan ' + tombol.dataset.nomor;
                form.querySelector('#tanggal_isi_ulang').required = isiUlang;
                form.querySelector('#tanggal_kedaluwarsa').required = isiUlang;
                form.querySelector('#infoTanggal').textContent = isiUlang
                    ? 'Wajib untuk isi ulang.'
                    : 'Isi bila alat baru punya tanggal kedaluwarsa.';
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalSelesai')).show();
            });
        });
    </script>
@endsection

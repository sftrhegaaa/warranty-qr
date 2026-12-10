@extends('admin.layouts.app')

@section('content')
<div class="container-fluid">
    <div class="d-flex align-items-center mb-3">
        <h3 class="mb-0 me-3">Data Produk QR</h3>
        {{-- <form action="{{ route('admin.produk_qr.import') }}" method="POST" enctype="multipart/form-data"
            class="">
            @csrf
            <input type="file" name="file" required>
            <button type="submit" class="btn btn-success btn-sm">
                Import Excel
            </button>
        </form> --}}
        <div class="ms-auto d-flex gap-2 me-3">
        
       @if(session('last_id'))
            <a href="{{ route('admin.stiker.a4', session('last_id')) }}"
            class="btn btn-success mt-2">
                Download Qr
            </a>
        @endif
        @if(isset($start) && isset($end))
            <a href="{{ route('admin.stiker.a4', ['start' => $start, 'end' => $end]) }}"
                class="btn btn-success mt-2">
                        Download Qr
            </a>  
        @endif

  <!-- Button trigger modal -->
<button type="button" class="btn btn-success btn-sm   " data-bs-toggle="modal" data-bs-target="#exampleModal">
 <i class="fa fa-upload" aria-hidden="true"></i>  Import Excel
</button>

<!-- Modal -->
<div class="modal fade" id="exampleModal" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="exampleModalLabel">Upload File Excel</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
         <label for="file" class="form-label">Pilih file Excel</label>
        <input type="file" class="form-control" id="fileInput" name="file" accept=".xlsx, .xls" required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Close</button>
        <button onclick="uploadData()" class="btn btn-success btn-sm">Upload</button>
      </div>
    </div>
  </div>
</div>
        </div>



        <button type="button" id="bulkDeleteBtn" class="btn btn-danger btn-sm me-2" disabled onclick="bulkDelete()">
            <i class="fa fa-trash" aria-hidden="true"></i> Hapus Terpilih (<span id="selectedCount">0</span>)
        </button>

        <a href="{{ route('admin.produk_qr.create') }}" class="btn btn-primary btn-sm">
            + Tambah Produk
        </a>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table id="usersTable" class="table table-bordered table-striped  align-middle text-center">
                    <thead class="table-dark">
                        <tr>
                            <th class="text-center" width="40">
                                <input type="checkbox" class="form-check-input" id="checkAll" title="Pilih semua di halaman ini">
                            </th>
                            <th class="text-center">No</th>
                            <th class="text-center">Kode Barang</th>
                            <th class="text-center">Nama Produk</th>
                            <th class="text-center">Warna</th>
                            <th class="text-center">Nama Toko</th>
                            <th class="text-center">QR Code</th>
                            <th class="text-center">Download</th>
                            <th class="text-center">Status</th>
                            <th width="120" class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script>
$(document).ready(function () {
    $('#usersTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        info: true,
        processing: true,
        serverSide: true,
        searchDelay: 500,
        ajax: "{{ route('admin.produk_qr.data') }}",
        columns: [
            { data: 'checkbox', searchable: false, className: 'text-center' },
            { data: 'DT_RowIndex', searchable: false, className: 'text-center' },
            { data: 'kode_barang', className: 'text-center' },
            { data: 'nama_produk', className: 'text-center' },
            { data: 'warna', className: 'text-center' },
            { data: 'nama_toko', className: 'text-center', defaultContent: '' },
            { data: 'qr_label', searchable: false },
            { data: 'download', searchable: false, className: 'text-center' },
            { data: 'status_badge', searchable: false },
            { data: 'aksi', searchable: false, className: 'text-center' },
        ],
        lengthMenu: [5, 10, 25, 50, 100],
        pageLength: 10,
        language: {
            processing: "Memuat data...",
            search: "Cari:",
            lengthMenu: "Tampilkan _MENU_ data",
            info: "Menampilkan _START_ - _END_ dari _TOTAL_ data",
            paginate: {
                first: "Awal",
                last: "Akhir",
                next: "›",
                previous: "‹"
            },
            zeroRecords: "Data tidak ditemukan"
        }
    });
});
</script>
<script>
// ===== BULK DELETE =====
const selectedIds = new Set();

function refreshBulkUI() {
    $('#selectedCount').text(selectedIds.size);
    $('#bulkDeleteBtn').prop('disabled', selectedIds.size === 0);

    // status checkbox "pilih semua" mengikuti baris di halaman aktif
    const $rows = $('#usersTable tbody .row-check');
    const checked = $rows.filter(':checked').length;
    $('#checkAll')
        .prop('checked', $rows.length > 0 && checked === $rows.length)
        .prop('indeterminate', checked > 0 && checked < $rows.length);
}

$(document).on('change', '#usersTable .row-check', function () {
    const id = this.value;
    this.checked ? selectedIds.add(id) : selectedIds.delete(id);
    refreshBulkUI();
});

$(document).on('change', '#checkAll', function () {
    const isChecked = this.checked;
    $('#usersTable tbody .row-check').each(function () {
        this.checked = isChecked;
        isChecked ? selectedIds.add(this.value) : selectedIds.delete(this.value);
    });
    refreshBulkUI();
});

// saat pindah halaman / search, sinkronkan checkbox dengan pilihan yang tersimpan
$(document).on('draw.dt', '#usersTable', function () {
    $('#usersTable tbody .row-check').each(function () {
        this.checked = selectedIds.has(this.value);
    });
    refreshBulkUI();
});

async function bulkDelete() {
    if (selectedIds.size === 0) return;

    if (!confirm(`Yakin hapus ${selectedIds.size} produk terpilih?`)) {
        return;
    }

    const btn = document.getElementById('bulkDeleteBtn');
    btn.disabled = true;

    try {
        const response = await fetch("{{ route('admin.produk_qr.bulk_destroy') }}", {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
            },
            body: JSON.stringify({ ids: Array.from(selectedIds).map(Number) })
        });

        const result = await response.json();

        if (!response.ok || !result.success) {
            alert(result.message || 'Gagal menghapus data');
            btn.disabled = false;
            return;
        }

        window.location.reload();
    } catch (e) {
        alert('Terjadi kesalahan: ' + e.message);
        btn.disabled = false;
    }
}
</script>
<script>
   async function uploadData() {

    const file = document.getElementById('fileInput').files[0];

    if (!file) {
        alert('Pilih file terlebih dahulu');
        return;
    }

    const reader = new FileReader();

    reader.onload = async function(e) {

        const data = new Uint8Array(e.target.result);
        const workbook = XLSX.read(data, { type: 'array' });
        const sheet = workbook.Sheets[workbook.SheetNames[0]];
        let jsonData = XLSX.utils.sheet_to_json(sheet);
        console.log('Data Excel:', jsonData);
        const chunkSize = 20;

        let startId = null;
        let endId = null;

        for (let i = 0; i < jsonData.length; i += chunkSize) {

            const batch = jsonData.slice(i, i + chunkSize);

            const response = await fetch("{{ route('admin.produk_qr.import_batch') }}", {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({
                    data: batch,
                    start_id: startId   // 🔥 kirim startId sekali
                })
            });

            const result = await response.json();

            if (!result.success) {
                alert("Import gagal");
                return;
            }

            if (startId === null) {
                startId = result.start_id;
            }

            endId = result.end_id;
        }

        alert("Import selesai");

        window.location.href =
            "{{ route('admin.produk_qr.index') }}?start=" + startId + "&end=" + endId;
    };

    reader.readAsArrayBuffer(file);
}
</script>

<script>
document.addEventListener("DOMContentLoaded", function() {

    const url = new URL(window.location);

    if (url.searchParams.has('start') && url.searchParams.has('end')) {

        // hapus parameter tanpa reload
        url.searchParams.delete('start');
        url.searchParams.delete('end');

        window.history.replaceState({}, document.title, url.pathname);
    }

});
</script>


@endpush
@extends('layouts.admin.app')

@section('content')
@section('page_title', 'Data Cuti Karyawan')

    <x-admin.page-body>

        <x-admin.card>

            <div class="p-3">

                {{-- Ringkasan State Approval (klik untuk filter) --}}
                @php
                    $stateChips = [
                        ['key' => 'status', 'value' => 'pending_admin', 'state_key' => 'cuti-pengajuan_hr', 'label' => 'Persetujuan Pengajuan HR', 'count' => $pendingPengajuanHr ?? 0, 'cls' => 'bg-blue-100 text-blue-700 border-blue-200'],
                    ];
                @endphp
                <div class="flex flex-wrap items-center gap-2 mb-3">
                    @foreach ($stateChips as $chip)
                        <a href="{{ request()->fullUrlWithQuery([$chip['key'] => $chip['value']]) }}"
                            data-state-key="{{ $chip['state_key'] }}"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[11px] font-semibold no-underline transition-opacity hover:opacity-80 {{ $chip['cls'] }} {{ request($chip['key']) == $chip['value'] ? 'ring-2 ring-slate-300' : '' }}">
                            {{ $chip['label'] }}
                            <span class="tabular-nums" data-state-count>{{ $chip['count'] }}</span>
                        </a>
                    @endforeach
                </div>

                {{-- ================================================== --}}
                {{-- Filter --}}
                {{-- ================================================== --}}
                <form action="/panel/cuti" method="GET">

                    <div class="grid grid-cols-12 gap-2">
                        <div class="col-span-12 sm:col-span-3">
                            <x-admin.input
                                name="nama_karyawan"
                                placeholder="Cari Nama Karyawan"
                                value="{{ Request('nama_karyawan') }}"
                                autocomplete="off"
                            />
                        </div>
                        <div class="col-span-12 sm:col-span-2">
                            <x-admin.input
                                name="nik"
                                placeholder="Cari NIK"
                                value="{{ Request('nik') }}"
                                autocomplete="off"
                            />
                        </div>
                        <div class="col-span-12 sm:col-span-2">
                            <x-admin.select name="unit" placeholder="Semua Unit" :autoSubmit="true">
                                @foreach ($unitperusahaan as $u)
                                    <option value="{{ $u->unit }}" {{ Request('unit') == $u->unit ? 'selected' : '' }}>{{ $u->perusahaan }}</option>
                                @endforeach
                            </x-admin.select>
                        </div>
                        <div class="col-span-12 sm:col-span-3">
                            <x-admin.input
                                type="text"
                                name="tanggal"
                                id="tanggal"
                                placeholder="Filter Tanggal"
                                value="{{ Request('tanggal') }}"
                                autocomplete="off"
                                icon="calendar"
                            />
                        </div>
                        <div class="col-span-12 sm:col-span-2">
                            <x-admin.select name="status" placeholder="Semua Status" :autoSubmit="true">
                                <option value="draft" {{ Request('status') == 'draft' ? 'selected' : '' }}>Draft</option>
                                <option value="pending_admin" {{ Request('status') == 'pending_admin' ? 'selected' : '' }}>Persetujuan Pengajuan HR</option>
                                <option value="approved" {{ Request('status') == 'approved' ? 'selected' : '' }}>Disetujui</option>
                                <option value="rejected" {{ Request('status') == 'rejected' ? 'selected' : '' }}>Ditolak</option>
                            </x-admin.select>
                        </div>
                        <div class="col-span-12 sm:col-span-2">
                            <x-admin.button variant="primary" icon="search" type="submit" block>Cari</x-admin.button>
                        </div>
                    </div>

                </form>

                <div id="cutiPendingBanner" class="mt-2 flex items-center gap-2 px-3 py-2 rounded-lg bg-amber-50 border border-amber-200"
                     style="{{ ($pendingCuti ?? 0) > 0 ? '' : 'display:none;' }}">
                    <i data-lucide="clock" class="text-amber-600" style="width:16px;height:16px;"></i>
                    <span class="text-xs text-amber-800 font-medium"><span id="cutiPendingCount">{{ $pendingCuti ?? 0 }}</span> pengajuan cuti menunggu persetujuan Anda.</span>
                    <a href="/panel/cuti?status=pending_admin" class="text-xs font-semibold text-amber-700 underline ml-auto">Lihat</a>
                </div>

                {{-- ================================================== --}}
                {{-- Tabel Data Cuti --}}
                {{-- ================================================== --}}
                <div class="overflow-x-auto mt-2">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead>
                            <tr>
                                <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">No.</th>
                                <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">Tanggal Cuti</th>
                                <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">Karyawan</th>
                                <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">Jabatan</th>
                                <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">Unit</th>
                                <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">Durasi</th>
                                <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">Status</th>
                                <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">Keterangan</th>
                                <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>

                        <tbody id="cutiTableBody" class="divide-y divide-slate-200">
                            @include('admin.cuti._rows')
                        </tbody>
                    </table>
                </div>

                {{-- Pagination --}}
                <div id="cutiPagination" class="mt-2">
                    {{ $datacuti->appends(request()->all())->links() }}
                </div>

            </div>

        </x-admin.card>

    </x-admin.page-body>

    {{-- ================================================== --}}
    {{-- Modal Edit Cuti --}}
    {{-- ================================================== --}}
    <x-admin.modal id="modal-editcuti" title="Edit Data Cuti">
        <form id="formEditCuti" method="POST">
            @csrf
            <input type="hidden" name="cuti_id" id="edit_cuti_id">

            <x-admin.select name="durasi_hari" id="edit_durasi_hari" label="Durasi Cuti <span class='text-red-500'>*</span>" required>
                <option value="1">1 Hari</option>
                <option value="2">2 Hari</option>
                <option value="3">3 Hari</option>
            </x-admin.select>

            <div class="mb-2">
                <label class="block text-xs font-medium text-slate-600 mb-1">Tanggal Cuti <span class="text-red-500">*</span></label>
                <div id="editTanggalCutiFields" class="space-y-2"></div>
            </div>

            <div class="mb-2">
                <label class="block text-xs font-medium text-slate-600 mb-1">Keterangan</label>
                <textarea name="keterangan" id="edit_keterangan" rows="3" maxlength="500"
                    class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                    placeholder="Keterangan (opsional)"></textarea>
            </div>

            <div class="mt-2">
                <x-admin.button variant="primary" icon="save" type="submit" block>Simpan Perubahan</x-admin.button>
            </div>
        </form>
    </x-admin.modal>
@endsection

@push('myscript')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            flatpickr("#tanggal", {
                locale: "id",
                dateFormat: "Y-m-d",
                altInput: true,
                altFormat: "j F Y",
                allowInput: true,
                disableMobile: "true"
            });

            try {
                var tanggalInput = document.querySelector('form[action="/panel/cuti"] input[name="tanggal"]');
                if (tanggalInput) tanggalInput.addEventListener('change', function() {
                    this.closest('form').submit();
                });
            } catch (e) { console.warn('Filter init error:', e); }

            // Dynamic tanggal fields in edit modal
            var editDurasiSelect = document.getElementById('edit_durasi_hari');
            var editTanggalContainer = document.getElementById('editTanggalCutiFields');
            var editPickers = [];
            var editUsedDates = [];

            function destroyEditPickers() {
                editPickers.forEach(function(p) { try { p.destroy(); } catch (e) {} });
                editPickers = [];
            }

            function renderEditTanggalFields(count, values) {
                destroyEditPickers();
                editTanggalContainer.innerHTML = '';
                values = values || [];
                for (var i = 0; i < count; i++) {
                    var wrap = document.createElement('div');
                    wrap.innerHTML = '<input type="text" name="tanggal_cuti[]" class="edit-cuti-tanggal w-full px-3 py-2 text-sm border border-slate-300 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500" placeholder="Pilih Tanggal ' + (i + 1) + '" required value="' + (values[i] || '') + '">';
                    editTanggalContainer.appendChild(wrap);
                    var input = wrap.querySelector('input');
                    var fp = flatpickr(input, {
                        locale: "id",
                        dateFormat: "Y-m-d",
                        altInput: true,
                        altFormat: "j F Y",
                        allowInput: true,
                        disableMobile: true,
                        disable: (editUsedDates || []).slice()
                    });
                    editPickers.push(fp);
                }
            }

            editDurasiSelect.addEventListener('change', function() {
                var count = parseInt(this.value, 10) || 1;
                var existing = [];
                // Input bernama saja — alt input flatpickr ikut membawa class tapi tanpa name.
                editTanggalContainer.querySelectorAll('input[name="tanggal_cuti[]"]').forEach(function(inp) {
                    existing.push(inp.value);
                });
                renderEditTanggalFields(count, existing);
            });

            // Edit Cuti Modal
            document.addEventListener('click', function(e) {
                var btn = e.target.closest('.edit-cuti');
                if (btn) {
                    var id = btn.dataset.id;
                    var durasi = btn.dataset.durasi;
                    var tanggal = [];
                    try { tanggal = JSON.parse(btn.dataset.tanggal || '[]'); } catch (err) {}
                    try { editUsedDates = JSON.parse(btn.dataset.usedDates || '[]'); } catch (err) { editUsedDates = []; }
                    var keterangan = btn.dataset.keterangan || '';

                    document.getElementById('edit_cuti_id').value = id;
                    window.dispatchEvent(new CustomEvent('set-value', {
                        detail: { name: 'durasi_hari', value: String(durasi) },
                        bubbles: true
                    }));
                    document.getElementById('edit_keterangan').value = keterangan;
                    document.getElementById('formEditCuti').setAttribute('action', '/cuti/' + id + '/update');

                    var count = parseInt(durasi, 10) || 1;
                    renderEditTanggalFields(count, tanggal);

                    window.dispatchEvent(new CustomEvent('open-modal-modal-editcuti'));
                }
            });

            // Submit validation edit cuti
            document.getElementById('formEditCuti').addEventListener('submit', function(e) {
                var vals = [];
                // Input bernama saja — alt input flatpickr ikut membawa class tapi tanpa name.
                editTanggalContainer.querySelectorAll('input[name="tanggal_cuti[]"]').forEach(function(inp) {
                    if (inp.value) vals.push(inp.value);
                });
                if (new Set(vals).size !== vals.length) {
                    e.preventDefault();
                    Swal.fire({ icon: 'warning', text: 'Tanggal cuti tidak boleh sama', confirmButtonColor: '#3085d6' });
                    return;
                }
                var dupes = vals.filter(function(t) { return (editUsedDates || []).indexOf(t) !== -1; });
                if (dupes.length) {
                    e.preventDefault();
                    Swal.fire({ icon: 'warning', text: 'Tanggal ' + dupes.join(', ') + ' sudah pernah dipilih cuti lain.', confirmButtonColor: '#3085d6' });
                }
            });

            // Konfirmasi Setujui
            document.addEventListener('click', function(e) {
                var btn = e.target.closest('.approve-confirm');
                if (btn) {
                    var form = btn.closest('form');
                    e.preventDefault();

                    Swal.fire({
                        title: 'Setujui pengajuan cuti ini?',
                        text: "Kuota cuti karyawan akan dikurangi sesuai durasi cuti. Pastikan sisa kuota mencukupi.",
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonColor: '#059669',
                        cancelButtonColor: '#d33',
                        confirmButtonText: 'Setujui',
                        cancelButtonText: 'Batal',
                        backdrop: false
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });
                }
            });

            // Tolak Cuti — dialog SweetAlert2 dengan input alasan (konsisten dengan panel Lembur/WFH)
            document.addEventListener('click', function(e) {
                var btn = e.target.closest('.reject-cuti');
                if (btn) {
                    e.preventDefault();
                    var id = btn.dataset.id;
                    var nama = (btn.dataset.nama || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    var tanggal = (btn.dataset.tanggal || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

                    Swal.fire({
                        title: 'Tolak Pengajuan Cuti?',
                        html: 'Menolak pengajuan cuti <b>' + nama + '</b> (' + tanggal + '). Karyawan dapat mengupload ulang file yang sudah ditandatangani tanpa mengulang input data.',
                        input: 'textarea',
                        inputPlaceholder: 'Alasan penolakan...',
                        inputAttributes: { maxlength: 500, autocapitalize: 'off' },
                        showCancelButton: true,
                        confirmButtonColor: '#e11d48',
                        confirmButtonText: 'Tolak Pengajuan',
                        cancelButtonText: 'Batal',
                        inputValidator: function(v) {
                            if (!v || v.trim().length < 5) return 'Minimal 5 karakter';
                        }
                    }).then(function(res) {
                        if (res.isConfirmed) {
                            var form = document.createElement('form');
                            form.method = 'POST';
                            form.action = '/cuti/' + id + '/reject';
                            var csrf = document.createElement('input');
                            csrf.type = 'hidden';
                            csrf.name = '_token';
                            csrf.value = '{{ csrf_token() }}';
                            var reason = document.createElement('input');
                            reason.type = 'hidden';
                            reason.name = 'rejected_reason';
                            reason.value = res.value;
                            form.appendChild(csrf);
                            form.appendChild(reason);
                            document.body.appendChild(form);
                            form.submit();
                        }
                    });
                }
            });

            // Konfirmasi Hapus
            document.addEventListener('click', function(e) {
                var btn = e.target.closest('.delete-confirm');
                if (btn) {
                    var form = btn.closest('form');
                    e.preventDefault();

                    Swal.fire({
                        title: 'Yakin data ini akan dihapus?',
                        text: "Kuota cuti karyawan akan dikembalikan!",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#3085d6',
                        cancelButtonColor: '#d33',
                        confirmButtonText: 'Hapus Data',
                        backdrop: false
                    }).then(function(result) {
                        if (result.isConfirmed) {
                            form.submit();
                        }
                    });
                }
            });

            // ==================================================
            // Polling realtime tabel cuti (pola halaman Izin:
            // cek ringan dulu, baru render baris jika ada perubahan)
            // ==================================================
            var lastCheck = new Date().toISOString();
            var lastId = 0;

            function getCurrentFilters() {
                var params = new URLSearchParams(window.location.search);
                var filters = {};
                if (params.get('nama_karyawan')) filters.nama_karyawan = params.get('nama_karyawan');
                if (params.get('unit')) filters.unit = params.get('unit');
                if (params.get('status')) filters.status = params.get('status');
                if (params.get('tanggal')) filters.tanggal = params.get('tanggal');
                if (params.get('page')) filters.page = params.get('page');
                return filters;
            }

            function fetchTableData() {
                var qs = new URLSearchParams(getCurrentFilters()).toString();
                fetch('/api/realtime/admin/cuti-data' + (qs ? '?' + qs : ''), {
                        credentials: 'same-origin'
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        var tbody = document.getElementById('cutiTableBody');
                        var pagination = document.getElementById('cutiPagination');
                        if (tbody && data.html) tbody.innerHTML = data.html;
                        if (pagination && data.pagination) pagination.innerHTML = data.pagination;
                        if (window.lucide) lucide.createIcons();
                    }).catch(function() {});
            }

            function renderCutiPendingBanner(jumlah) {
                var banner = document.getElementById('cutiPendingBanner');
                if (!banner) return;
                var countEl = document.getElementById('cutiPendingCount');
                if (jumlah > 0) {
                    if (countEl) countEl.textContent = jumlah;
                    banner.style.display = '';
                } else {
                    banner.style.display = 'none';
                }
            }

            var cutiPollInterval = 5000;

            function pollCutiData() {
                fetch('/api/realtime/admin/cuti-check?last_check=' + encodeURIComponent(lastCheck)
                        + '&last_id=' + encodeURIComponent(lastId), {
                        credentials: 'same-origin'
                    })
                    .then(function(r) { return r.json(); })
                    .then(function(check) {
                        if (check.updated_data || check.new_data) {
                            lastCheck = new Date().toISOString();
                            fetchTableData();
                        }
                        if (typeof check.latest_id !== 'undefined' && check.latest_id) {
                            lastId = check.latest_id;
                        }
                        if (typeof check.pending_admin !== 'undefined') {
                            renderCutiPendingBanner(check.pending_admin);
                        }
                        cutiPollInterval = 5000;
                    }).catch(function() {
                        cutiPollInterval = Math.min(cutiPollInterval * 2, 30000);
                    });
            }

            function startCutiPoll() {
                setTimeout(function() {
                    pollCutiData();
                    startCutiPoll();
                }, cutiPollInterval);
            }
            pollCutiData();
            startCutiPoll();

            // Pagination via AJAX (tanpa reload halaman)
            var cutiPagination = document.getElementById('cutiPagination');
            if (cutiPagination) {
                cutiPagination.addEventListener('click', function(e) {
                    var link = e.target.closest('a');
                    if (!link) return;
                    e.preventDefault();
                    var apiUrl = link.href.replace('/panel/cuti', '/api/realtime/admin/cuti-data');
                    fetch(apiUrl, {
                            headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin'
                        })
                        .then(function(r) { return r.json(); })
                        .then(function(data) {
                            var tbody = document.getElementById('cutiTableBody');
                            var pagination = document.getElementById('cutiPagination');
                            if (tbody && data.html) tbody.innerHTML = data.html;
                            if (pagination && data.pagination) pagination.innerHTML = data.pagination;
                            if (window.lucide) lucide.createIcons();
                        }).catch(function() {});
                });
            }

            if (window.lucide) lucide.createIcons();
        });
    </script>
@endpush

@extends('layouts.admin.app')

@section('content')

@section('page_title', 'Monitoring Presensi')

<x-admin.page-body>

    @can('laporan-view')
    <x-admin.card class="mb-3">
        <div class="p-3" x-data="{ open: false }">
            <button type="button" @click="open = !open"
                class="w-full flex items-center gap-2 text-left">
                <span class="flex-shrink-0 w-4 h-4 text-blue-600">
                    <i data-lucide="file-text" style="width:16px;height:16px;"></i>
                </span>
                <span class="flex-1 text-sm font-semibold text-slate-700">
                    Cetak Laporan Presensi (Periode Cut-off)
                </span>
                <span class="text-xs text-slate-400 hidden sm:inline">
                    Rekap presensi per karyawan, periode 21 - 20
                </span>
                <svg class="w-4 h-4 text-slate-400 transition-transform duration-200"
                    :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </button>

            <div x-show="open" x-collapse x-cloak class="mt-3 border-t border-slate-100 pt-3">
                @include('admin.presensi._form-laporan')
            </div>
        </div>
    </x-admin.card>
    @endcan

    <x-admin.card>

        <div class="p-3">

            @role('super_admin')
            <div class="flex items-center justify-start mb-3">
                <x-admin.button variant="primary" icon="plus" id="btnTambahPresensi">Tambah Data Absensi</x-admin.button>
            </div>
            @endrole

            {{-- Error validasi (mis. dari form Tambah Data Absensi) --}}
            @if ($errors->any())
                <div class="mb-3 bg-rose-50 border border-rose-200 rounded-lg p-3">
                    <p class="text-[12px] font-semibold text-rose-700">Data tidak tersimpan — periksa isian berikut:</p>
                    <ul class="mt-1 space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li class="text-[11px] text-rose-600">• {{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- ================================================== --}}
            {{-- Filter --}}
            {{-- ================================================== --}}
            <x-admin.input type="text" name="tanggal" id="tanggal" placeholder="Pilih Tanggal Presensi"
                autocomplete="off" value="{{ request('tanggal', date('Y-m-d')) }}" icon="calendar" />

            <div class="grid grid-cols-12 gap-2">
                <div class="col-span-12 md:col-span-3">
                    <x-admin.input name="nama_karyawan" id="nama_karyawan" placeholder="Cari Nama Karyawan"
                        autocomplete="off" />
                </div>
                <div class="col-span-12 md:col-span-3">
                    <x-admin.select name="unit" id="unit" searchable placeholder="Semua Unit">
                        @foreach ($unitperusahaan as $u)
                            <option value="{{ $u->unit }}" {{ Request('unit') == $u->unit ? 'selected' : '' }}>
                                {{ $u->unit }}</option>
                        @endforeach
                    </x-admin.select>
                </div>
                <div class="col-span-12 md:col-span-2">
                    <x-admin.select name="filter_ketepatan" id="filter_ketepatan" placeholder="Semua Ketepatan">
                        <option value="-1">Semua Ketepatan</option>
                        <option value="0">Tepat Waktu</option>
                        <option value="1">Terlambat</option>
                    </x-admin.select>
                </div>
                <div class="col-span-12 md:col-span-2">
                    <x-admin.select name="filter_anomali" id="filter_anomali" placeholder="Semua Lokasi">
                        <option value="-1">Semua Lokasi</option>
                        <option value="1">Anomali Saja</option>
                    </x-admin.select>
                </div>
                <div class="col-span-12 md:col-span-2">
                    <x-admin.button variant="primary" icon="search" id="btnCari" block>Cari Data</x-admin.button>
                </div>
            </div>

            {{-- ================================================== --}}
            {{-- Tabel Monitoring --}}
            {{-- ================================================== --}}
            <div class="overflow-x-auto mt-2">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead>
                        <tr>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                No.</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                NIK</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Nama Karyawan</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Unit Perusahaan</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Masuk</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Foto Masuk</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Pulang</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Foto Pulang</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Keterangan Presensi</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Lokasi</th>
                        </tr>
                    </thead>
                    <tbody id="loadpresensi" class="divide-y divide-slate-200">
                    </tbody>
                </table>
            </div>

        </div>

    </x-admin.card>

</x-admin.page-body>

{{-- ================================================== --}}
{{-- Modal Peta --}}
{{-- ================================================== --}}
<x-admin.modal id="modal-tampilkanpeta" title="Lokasi Presensi Karyawan">
    <div id="loadmap">
        {{-- Map akan dimuat menggunakan AJAX --}}
    </div>
</x-admin.modal>

{{-- ================================================== --}}
{{-- Modal Edit Presensi --}}
{{-- ================================================== --}}
<x-admin.modal id="modal-editpresensi" title="Edit Data Presensi">
    <form id="formEditPresensi" method="POST">
        @csrf
        <input type="hidden" name="presensi_id" id="edit_presensi_id">

        <x-admin.input type="time" name="jam_in" id="edit_jam_in"
            label="Jam Masuk <span class='text-red-500'>*</span>" step="1" required />

        <x-admin.input type="time" name="jam_out" id="edit_jam_out" label="Jam Pulang" step="1" />
        <small class="text-slate-500 text-xs">Kosongkan jika belum presensi pulang</small>

        <div class="mt-3">
            <label class="block text-xs font-medium text-slate-600 mb-1">Keterangan Presensi</label>
            <span id="preview_keterangan"
                class="inline-flex items-center rounded-full bg-green-100 text-green-700 text-[10px] px-2 py-0.5 font-medium">
                Tepat Waktu
            </span>
            <small class="block mt-1 text-slate-500 text-xs">Keterangan menyesuaikan jam masuk yang dipilih.</small>
        </div>

        <div class="mt-2">
            <x-admin.button variant="primary" icon="save" type="submit" block>Simpan Perubahan</x-admin.button>
        </div>
    </form>
</x-admin.modal>

{{-- ================================================== --}}
{{-- Modal Tambah Data Absensi Manual (khusus superadmin) --}}
{{-- ================================================== --}}
@role('super_admin')
<x-admin.modal id="modal-tambahpresensi" title="Tambah Data Absensi">
    <form id="formTambahPresensi" method="POST" action="/presensi/tambah">
        @csrf

        <x-admin.select name="nik" id="tambah_nik" searchable label="Karyawan <span class='text-red-500'>*</span>" placeholder="Pilih karyawan (bisa cari)" required>
            @foreach ($datakaryawan as $k)
                <option value="{{ $k->nik }}">{{ $k->nama_lengkap }} — {{ $k->nik }} ({{ $k->unit ?? '-' }})</option>
            @endforeach
        </x-admin.select>

        <x-admin.input type="date" name="tgl_presensi" id="tambah_tgl" label="Tanggal Presensi <span class='text-red-500'>*</span>" value="{{ old('tgl_presensi', date('Y-m-d')) }}" required />

        <x-admin.input type="time" name="jam_in" id="tambah_jam_in" label="Jam Masuk <span class='text-red-500'>*</span>" step="1" value="{{ old('jam_in') }}" required />

        <x-admin.input type="time" name="jam_out" id="tambah_jam_out" label="Jam Pulang" step="1" value="{{ old('jam_out') }}" />
        <small class="text-slate-500 text-xs">Kosongkan jika belum presensi pulang</small>

        <div class="mt-3">
            <label class="block text-xs font-medium text-slate-600 mb-1">Lokasi</label>
            <input type="text" readonly
                class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm bg-slate-50 text-slate-500"
                value="-6.201353682639681, 106.88734737301552">
            <input type="hidden" name="lokasi" value="-6.201353682639681,106.88734737301552">
            <small class="text-slate-500 text-xs">Lokasi default kantor untuk input manual.</small>
        </div>

        <div class="mt-3">
            <label class="block text-xs font-medium text-slate-600 mb-1">Keterangan Presensi</label>
            <span id="preview_keterangan_tambah"
                class="inline-flex items-center rounded-full bg-slate-100 text-slate-500 text-[10px] px-2 py-0.5 font-medium">-</span>
            <small class="block mt-1 text-slate-500 text-xs">Tepat waktu / terlambat mengikuti jam masuk unit karyawan terpilih.</small>
        </div>

        <div class="mt-2">
            <x-admin.button variant="primary" icon="save" type="submit" block>Simpan Data</x-admin.button>
        </div>
    </form>
</x-admin.modal>
@endrole

@endsection

@push('myscript')
<script>
    // Form laporan presensi (accordion di atas) — preview periode cut-off
    function laporanForm() {
        return {
            tipeExport: 'perusahaan',
            bulan: '{{ date("m") }}',
            tahun: '{{ date("Y") }}',

            get cutoffText() {
                const namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                const b = parseInt(this.bulan) || 1;
                const t = parseInt(this.tahun) || 2025;

                let startMonth = b - 1;
                let startYear = t;
                if (startMonth === 0) {
                    startMonth = 12;
                    startYear = t - 1;
                }

                return `21 ${namaBulan[startMonth]} ${startYear} - 20 ${namaBulan[b]} ${t}`;
            },

            init() {
                const self = this;
                const bulanInput = document.querySelector('input[name="bulan"]');
                const tahunInput = document.querySelector('input[name="tahun"]');
                if (bulanInput) {
                    bulanInput.addEventListener('change', function() { self.bulan = this.value; });
                    bulanInput.addEventListener('input', function() { self.bulan = this.value; });
                }
                if (tahunInput) {
                    tahunInput.addEventListener('change', function() { self.tahun = this.value; });
                    tahunInput.addEventListener('input', function() { self.tahun = this.value; });
                }
            }
        }
    }

    document.addEventListener('DOMContentLoaded', function() {

        flatpickr("#tanggal", {
            locale: "id",
            dateFormat: "Y-m-d",
            altInput: true,
            altFormat: "j F Y",
            allowInput: true,
            disableMobile: "true"
        });

        // ==================================================
        // Form laporan: Unit -> dropdown Karyawan (searchable)
        // ==================================================
        (function() {
            var laporanUnit = document.getElementById('laporan_unit');
            if (laporanUnit) {
                laporanUnit.addEventListener('change', function() {
                    var unit = this.value;

                    fetch('/getkaryawanbyunit', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: new URLSearchParams({
                                unit: unit
                            })
                        })
                        .then(function(r) {
                            return r.json();
                        })
                        .then(function(res) {
                            var opts = [{
                                value: '',
                                label: 'Pilih Karyawan'
                            }];
                            res.forEach(function(item) {
                                opts.push({
                                    value: item.nik,
                                    label: item.nama_lengkap
                                });
                            });
                            window.dispatchEvent(
                                new CustomEvent('options-updated', {
                                    detail: {
                                        name: 'nik_laporan',
                                        options: opts
                                    }
                                })
                            );
                        });
                });
            }
        })();

        // ==================================================
        // Load Data Presensi
        // ==================================================
        function loadpresensi() {

            var tanggal = document.getElementById('tanggal').value;
            var nama_karyawan = document.getElementById('nama_karyawan').value;
            var unit = document.getElementById('unit').value;
            var filterKetepatan = document.getElementById('filter_ketepatan').value;
            var filterAnomali = document.getElementById('filter_anomali').value;

            fetch('/getpresensi', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: new URLSearchParams({
                        tanggal: tanggal,
                        nama_karyawan: nama_karyawan,
                        unit: unit,
                        filter_ketepatan: filterKetepatan,
                        filter_anomali: filterAnomali
                    })
                })
                .then(function(r) {
                    return r.text();
                })
                .then(function(html) {
                    document.getElementById('loadpresensi').innerHTML = html;
                    // Render ulang icon lucide untuk konten hasil AJAX
                    // (mis. placeholder "foto tidak tersedia").
                    if (window.lucide) lucide.createIcons();
                });

        }

        // ==================================================
        // Filter Berdasarkan Tanggal
        // ==================================================
        document.getElementById('tanggal').addEventListener('change', loadpresensi);

        // ==================================================
        // Button Cari
        // ==================================================
        document.getElementById('btnCari').addEventListener('click', loadpresensi);

        // ==================================================
        // Load Pertama Kali
        // ==================================================
        loadpresensi();

        // ==================================================
        // Preview Foto Presensi
        // ==================================================
        document.addEventListener('click', function(e) {
            var el = e.target.closest('.foto-monitoring');
            if (el) {
                Swal.fire({
                    imageUrl: el.getAttribute('src'),
                    imageAlt: 'Foto Presensi',
                    showConfirmButton: false,
                    showCloseButton: true,
                    width: '480px',
                    backdrop: false
                });
            }
        });

        // ==================================================
        // Edit Presensi Modal + Preview Keterangan
        // ==================================================
        var editJamMasuk = '08:00:00';

        function toSeconds(jam) {
            if (!jam) return null;
            var parts = jam.split(':');
            var jam2 = parseInt(parts[0], 10);
            var menit = parseInt(parts[1] || '0', 10);
            if (isNaN(jam2) || isNaN(menit)) return null;
            return jam2 * 3600 + menit * 60;
        }

        function hitungTerlambatPreview(jamMasuk, jamAbsen) {
            var masuk = toSeconds(jamMasuk);
            var absen = toSeconds(jamAbsen);
            if (masuk === null || absen === null) return null;
            if (absen <= masuk) return 0;

            return Math.max(0, Math.floor((absen - masuk) / 60));
        }

        function renderPreviewKeterangan() {
            var el = document.getElementById('preview_keterangan');
            if (!el) return;

            var terlambat = hitungTerlambatPreview(editJamMasuk,
                document.getElementById('edit_jam_in').value);

            if (terlambat === null) {
                el.textContent = '-';
                el.className = 'inline-flex items-center rounded-full bg-slate-100 text-slate-500 text-[10px] px-2 py-0.5 font-medium';
            } else if (terlambat > 0) {
                el.textContent = 'Terlambat ' + terlambat + 'm';
                el.className = 'inline-flex items-center rounded-full bg-red-100 text-red-700 text-[10px] px-2 py-0.5 font-medium';
            } else {
                el.textContent = 'Tepat Waktu';
                el.className = 'inline-flex items-center rounded-full bg-green-100 text-green-700 text-[10px] px-2 py-0.5 font-medium';
            }
        }

        document.getElementById('edit_jam_in').addEventListener('input', renderPreviewKeterangan);
        document.getElementById('edit_jam_in').addEventListener('change', renderPreviewKeterangan);

        document.addEventListener('click', function(e) {
            var btn = e.target.closest('.edit-presensi');
            if (btn) {
                e.preventDefault();
                var id = btn.dataset.id;
                var jamIn = btn.dataset.jam_in;
                var jamOut = btn.dataset.jam_out;

                editJamMasuk = btn.dataset.jam_masuk || '08:00:00';

                document.getElementById('edit_presensi_id').value = id;
                document.getElementById('edit_jam_in').value = jamIn || '';
                document.getElementById('edit_jam_out').value = jamOut || '';
                document.getElementById('formEditPresensi').setAttribute('action', '/presensi/' + id +
                    '/update');
                renderPreviewKeterangan();
                window.dispatchEvent(new CustomEvent('open-modal-modal-editpresensi'));
            }
        });

        // ==================================================
        // Tambah Data Absensi Manual (khusus superadmin)
        // ==================================================
        try {
            var btnTambahPresensi = document.getElementById('btnTambahPresensi');
            if (btnTambahPresensi) {
                var karyawanUnitMap = @json($datakaryawan->pluck('unit', 'nik'));
                var jamMasukUnitMap = @json($jamMasukMap);

                var renderPreviewTambah = function () {
                    var el = document.getElementById('preview_keterangan_tambah');
                    if (!el) return;

                    var nikEl = document.getElementById('tambah_nik');
                    var unit = nikEl ? karyawanUnitMap[nikEl.value] : null;
                    var jamMasuk = (unit && jamMasukUnitMap[unit]) ? jamMasukUnitMap[unit] : '08:00:00';
                    var terlambat = hitungTerlambatPreview(jamMasuk,
                        document.getElementById('tambah_jam_in').value);

                    if (terlambat === null) {
                        el.textContent = '-';
                        el.className = 'inline-flex items-center rounded-full bg-slate-100 text-slate-500 text-[10px] px-2 py-0.5 font-medium';
                    } else if (terlambat > 0) {
                        el.textContent = 'Terlambat ' + terlambat + 'm';
                        el.className = 'inline-flex items-center rounded-full bg-red-100 text-red-700 text-[10px] px-2 py-0.5 font-medium';
                    } else {
                        el.textContent = 'Tepat Waktu';
                        el.className = 'inline-flex items-center rounded-full bg-green-100 text-green-700 text-[10px] px-2 py-0.5 font-medium';
                    }
                };

                btnTambahPresensi.addEventListener('click', function () {
                    window.dispatchEvent(new CustomEvent('open-modal-modal-tambahpresensi'));
                    renderPreviewTambah();
                });

                // Buka kembali modal setelah validasi gagal (isian lama sudah
                // terisi ulang oleh old() dan error ditampilkan di atas tabel).
                @if (old('nik'))
                window.dispatchEvent(new CustomEvent('open-modal-modal-tambahpresensi'));
                renderPreviewTambah();
                @endif

                var nikTambahEl = document.getElementById('tambah_nik');
                if (nikTambahEl) {
                    nikTambahEl.addEventListener('change', renderPreviewTambah);
                    nikTambahEl.addEventListener('input', renderPreviewTambah);
                }
                var jamInTambahEl = document.getElementById('tambah_jam_in');
                if (jamInTambahEl) {
                    jamInTambahEl.addEventListener('input', renderPreviewTambah);
                    jamInTambahEl.addEventListener('change', renderPreviewTambah);
                }
            }
        } catch (e) { console.warn('Tambah presensi handler error:', e); }

        // ==================================================
        // Konfirmasi Hapus Presensi
        // ==================================================
        document.addEventListener('click', function(e) {
            var btn = e.target.closest('.delete-confirm');
            if (btn) {
                var form = btn.closest('form');
                e.preventDefault();

                Swal.fire({
                    title: 'Yakin data presensi ini akan dihapus?',
                    text: "Data yang sudah dihapus tidak bisa dikembalikan!",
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
        // Inisialisasi Peta dari data-* attributes
        // ==================================================
        function initMapFromContainer() {
            var mapEl = document.getElementById('map');
            if (!mapEl || !mapEl.dataset.lokasi) return;

            var lokasi = mapEl.dataset.lokasi.split(',');
            var latitude = lokasi[0];
            var longitude = lokasi[1];
            var label = mapEl.dataset.label || '';
            var color = mapEl.dataset.color || 'red';
            var fillColor = color === 'blue' ? '#0d6efd' : '#f03';

            var map = L.map('map').setView([latitude, longitude], 16);

            L.tileLayer('https://{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', {
                maxZoom: 20,
                subdomains: ['mt0', 'mt1', 'mt2', 'mt3']
            }).addTo(map);

            var marker = L.marker([latitude, longitude]).addTo(map);
            marker.bindPopup(label);

            L.circle([latitude, longitude], {
                color: color,
                fillColor: fillColor,
                fillOpacity: 0.5,
                radius: 15
            }).addTo(map);

            setTimeout(function() {
                map.invalidateSize();
                marker.openPopup();
            }, 300);
        }

        // ==================================================
        // Tampilkan Peta Masuk (event delegation)
        // ==================================================
        document.addEventListener('click', function(e) {
            var btn = e.target.closest('.tampilkanpetamasuk');
            if (btn) {
                e.preventDefault();
                var id = btn.getAttribute('data-id');
                var mapContainer = document.getElementById('loadmap');

                fetch('/tampilkanpetamasuk', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: new URLSearchParams({
                        id: id
                    })
                }).then(function(r) {
                    return r.text();
                }).then(function(html) {
                    if (mapContainer) mapContainer.innerHTML = html;
                    window.dispatchEvent(new CustomEvent('open-modal-modal-tampilkanpeta'));
                    setTimeout(initMapFromContainer, 150);
                });
            }
        });

        // ==================================================
        // Tampilkan Peta Pulang (event delegation)
        // ==================================================
        document.addEventListener('click', function(e) {
            var btn = e.target.closest('.tampilkanpetapulang');
            if (btn) {
                e.preventDefault();
                var id = btn.getAttribute('data-id');
                var mapContainer = document.getElementById('loadmap');

                fetch('/tampilkanpetapulang', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: new URLSearchParams({
                        id: id
                    })
                }).then(function(r) {
                    return r.text();
                }).then(function(html) {
                    if (mapContainer) mapContainer.innerHTML = html;
                    window.dispatchEvent(new CustomEvent('open-modal-modal-tampilkanpeta'));
                    setTimeout(initMapFromContainer, 150);
                });
            }
        });

        if (window.lucide) lucide.createIcons();

    });
</script>
@endpush

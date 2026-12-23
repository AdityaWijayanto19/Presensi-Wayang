@extends('layouts.admin.app')

@section('content')

@section('page_title', 'Data Karyawan')

<x-admin.page-body>

    <x-admin.card>

        <div class="p-3">

            {{-- ================================================== --}}
            {{-- Button Tambah --}}
            {{-- ================================================== --}}
            @can('karyawan-create')
                <div class="mb-2">
                    <x-admin.button variant="primary" icon="user-plus" href="#" id="btnTambahkaryawan">Tambah Data
                        Karyawan</x-admin.button>
                </div>
            @endcan

            {{-- ================================================== --}}
            {{-- Filter --}}
            {{-- ================================================== --}}
            <form action="/panel/karyawan" method="GET">
                <div class="grid grid-cols-12 gap-2 mb-2">
                    <div class="col-span-12 md:col-span-4">
                        <x-admin.input name="nama_karyawan" id="nama_karyawan" placeholder="Cari Nama atau NIK"
                            value="{{ Request('nama_karyawan') }}" autocomplete="off" />
                    </div>
                    <div class="col-span-12 md:col-span-2">
                        <x-admin.select name="jabatan_filter" placeholder="Semua Jabatan">
                            <option value="Intern" {{ Request('jabatan_filter') == 'Intern' ? 'selected' : '' }}>Intern
                            </option>
                            <option value="Staff" {{ Request('jabatan_filter') == 'Staff' ? 'selected' : '' }}>Staff
                            </option>
                            <option value="SPV" {{ Request('jabatan_filter') == 'SPV' ? 'selected' : '' }}>Supervisor
                            </option>
                            <option value="Manager" {{ Request('jabatan_filter') == 'Manager' ? 'selected' : '' }}>
                                Manager
                            </option>
                            <option value="GM" {{ Request('jabatan_filter') == 'GM' ? 'selected' : '' }}>GM</option>
                            <option value="Direktur" {{ Request('jabatan_filter') == 'Direktur' ? 'selected' : '' }}>
                                Direktur
                            </option>
                        </x-admin.select>
                    </div>
                    <div class="col-span-12 md:col-span-2">
                        <x-admin.select name="unit" searchable>
                            <option value="">Pilih Unit Perusahaan</option>
                            @foreach ($unitperusahaan as $u)
                                <option value="{{ $u->unit }}" {{ Request('unit') == $u->unit ? 'selected' : '' }}>
                                    {{ $u->unit }}</option>
                            @endforeach
                        </x-admin.select>
                    </div>
                    <div class="col-span-12 md:col-span-2">
                        <x-admin.button variant="primary" icon="search" type="submit" block>Cari Data</x-admin.button>
                    </div>
                </div>
            </form>

            {{-- ================================================== --}}
            {{-- Table --}}
            {{-- ================================================== --}}
            <div class="overflow-x-auto -mx-1 px-1">
                <table class="min-w-[720px] w-full divide-y divide-slate-200">
                    <thead>
                        <tr>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                No</th>
                            <th
                                class="hidden md:table-cell px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                NIK</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Nama</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Jabatan</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Posisi</th>
                            <th
                                class="hidden md:table-cell px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Atasan</th>
                            <th
                                class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                No. HP</th>
                            <th
                                class="hidden md:table-cell px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Foto</th>
                            <th
                                class="hidden md:table-cell px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider">
                                Unit Perusahaan</th>
                            <th class="px-2 py-1.5 text-left text-[11px] font-medium text-slate-500 uppercase tracking-wider"
                                width="170">Aksi</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach ($karyawan as $k)
                            @php
                                $path = asset('storage/uploads/karyawan/' . $k->foto);
                            @endphp

                            <tr class="hover:bg-slate-50">
                                <td class="px-2 py-1.5 text-xs">
                                    {{ $loop->iteration + $karyawan->firstItem() - 1 }}
                                </td>
                                <td class="hidden md:table-cell px-2 py-1.5 text-xs">
                                    {{ $k->nik }}
                                </td>
                                <td class="px-2 py-1.5 text-xs truncate-cell">
                                    {{ $k->nama_lengkap }}
                                </td>
                                <td class="px-2 py-1.5 text-xs">
                                    @if ($k->jabatan)
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                                            {{ $k->jabatan == 'Direktur' ? 'bg-red-100 text-red-700' : ($k->jabatan == 'GM' ? 'bg-yellow-100 text-yellow-700' : ($k->jabatan == 'Manager' ? 'bg-cyan-100 text-cyan-700' : ($k->jabatan == 'Supervisor' ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-600'))) }}">{{ $k->jabatan }}</span>
                                    @else
                                        <span class="text-slate-500">—</span>
                                    @endif
                                </td>
                                <td class="px-2 py-1.5 text-xs truncate-cell">
                                    {{ $k->posisi }}
                                </td>
                                <td class="hidden md:table-cell px-2 py-1.5 text-xs truncate-cell">
                                    @if ($k->jabatan == 'Direktur')
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700">Langsung
                                            Admin</span><br><small class="text-slate-500">Manager HRGA</small>
                                    @else
                                        {{ $k->atasan->nama_lengkap ?? 'Manager HRGA' }}
                                        @if (!empty($k->atasan->jabatan))
                                            <br><small class="text-slate-500">{{ $k->atasan->jabatan }}</small>
                                        @endif
                                    @endif
                                </td>
                                <td class="px-2 py-1.5 text-xs">
                                    {{ $k->no_hp }}
                                </td>
                                <td class="hidden md:table-cell px-2 py-1.5 text-xs">
                                    @if ($k->foto)
                                        <div class="relative w-8 h-8">
                                            <img src="{{ $path }}?v={{ time() }}"
                                                class="w-8 h-8 rounded-full foto-karyawan absolute inset-0"
                                                style="cursor:pointer;" alt="{{ $k->nama_lengkap }}"
                                                onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                            <div class="w-8 h-8 rounded-full bg-slate-100 items-center justify-center absolute inset-0"
                                                style="display:none;">
                                                <i data-lucide="user" style="width:16px;height:16px;"></i>
                                            </div>
                                        </div>
                                    @else
                                        <div class="w-8 h-8 rounded-full bg-slate-100 flex items-center justify-center">
                                            <i data-lucide="user" style="width:16px;height:16px;"></i>
                                        </div>
                                    @endif
                                </td>
                                <td class="hidden md:table-cell px-2 py-1.5 text-xs truncate-cell">
                                    {{ $k->unitperusahaan->perusahaan ?? '' }}
                                </td>
                                <td class="px-2 py-1.5 text-xs">
                                    <div x-data="{ open: false, posTop: 0, posLeft: 0 }"
                                        @keydown.escape.window="open = false"
                                        @click.outside="open = false">
                                        <button type="button" x-ref="trigger"
                                            @click="open = !open; if(open) { $nextTick(() => { const r = $refs.trigger.getBoundingClientRect(); posTop = r.bottom + 4; posLeft = r.right - 160; }) }"
                                            class="inline-flex items-center justify-center w-7 h-7 rounded hover:bg-slate-100 transition-colors text-slate-500 hover:text-slate-700">
                                            <i data-lucide="ellipsis-vertical" style="width:14px;height:14px;"></i>
                                        </button>
                                        <div x-show="open" x-cloak x-ref="menu"
                                            :style="`top: ${posTop}px; left: ${posLeft}px`"
                                            x-transition:enter="transition ease-out duration-100"
                                            x-transition:enter-start="opacity-0 scale-95"
                                            x-transition:enter-end="opacity-100 scale-100"
                                            x-transition:leave="transition ease-in duration-75"
                                            x-transition:leave-start="opacity-100 scale-100"
                                            x-transition:leave-end="opacity-0 scale-95"
                                            class="fixed z-[999] w-40 bg-white rounded-lg shadow-lg border border-slate-200 py-1">
                                            @can('karyawan-view')
                                                <button type="button"
                                                    class="w-full text-left px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50 flex items-center gap-2 detail-karyawan"
                                                    data-nik="{{ $k->nik }}" @click="open = false">
                                                    <i data-lucide="eye" style="width:12px;height:12px;"></i>
                                                    Detail
                                                </button>
                                            @endcan
                                            @can('karyawan-edit')
                                                <button type="button"
                                                    class="w-full text-left px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50 flex items-center gap-2 edit"
                                                    nik="{{ $k->nik }}" page="{{ request()->get('page', 1) }}"
                                                    @click="open = false">
                                                    <i data-lucide="pencil" style="width:12px;height:12px;"></i>
                                                    Edit
                                                </button>
                                            @endcan
                                            @can('karyawan-delete')
                                                <form action="/karyawan/{{ $k->nik }}/delete" method="POST"
                                                    class="m-0">
                                                    @csrf
                                                    <button type="submit"
                                                        class="w-full text-left px-3 py-1.5 text-xs text-rose-600 hover:bg-rose-50 flex items-center gap-2 delete-confirm">
                                                        <i data-lucide="trash-2" style="width:12px;height:12px;"></i>
                                                        Hapus
                                                    </button>
                                                </form>
                                            @endcan
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-2">
                {{ $karyawan->links() }}
            </div>

        </div>

    </x-admin.card>

</x-admin.page-body>

{{-- ================================================== --}}
{{-- Modal Form Karyawan (Create / Edit) --}}
{{-- ================================================== --}}
<template id="formTemplate">
    @include('admin.karyawan._form', ['unitperusahaan' => $unitperusahaan, 'karyawan' => null])
</template>

<x-admin.modal id="modal-karyawanform" title="Form Karyawan">
    <div id="formContainer"></div>
</x-admin.modal>

{{-- ================================================== --}}
{{-- Modal Detail Karyawan --}}
{{-- ================================================== --}}
<x-admin.modal id="modal-detailkaryawan" title="Detail Karyawan">
    <div class="flex items-center gap-3">
        <div class="relative w-16 h-16 shrink-0">
            <div id="detail_foto_placeholder"
                class="w-16 h-16 rounded-xl bg-slate-100 border border-slate-200 flex items-center justify-center">
                <i data-lucide="user" style="width:24px;height:24px;"></i>
            </div>
            <img id="detail_foto" alt=""
                class="w-16 h-16 rounded-xl object-cover border border-slate-200 absolute inset-0"
                style="display:none;" onerror="this.style.display='none';">
        </div>
        <div class="min-w-0">
            <div id="detail_nama" class="text-sm font-bold text-slate-800 truncate">-</div>
            <div class="text-xs text-slate-500"><span id="detail_nik">-</span> &middot; <span
                    id="detail_jabatan">-</span></div>
            <div class="mt-1 flex items-center gap-1">
                <span id="detail_status_cuti"></span>
                <span id="detail_ultah" style="display:none;"
                    class="inline-flex items-center rounded-full bg-pink-100 text-pink-700 text-[10px] px-2 py-0.5 font-medium">Ulang
                    Tahun</span>
            </div>
        </div>
    </div>

    <div class="mt-3 grid grid-cols-2 gap-x-3 gap-y-2.5 text-xs">
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Posisi</div>
            <div id="detail_posisi" class="text-slate-700 font-medium">-</div>
        </div>
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Unit / Perusahaan</div>
            <div id="detail_unit" class="text-slate-700 font-medium">-</div>
        </div>
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Role Approved</div>
            <div id="detail_role" class="text-slate-700 font-medium">-</div>
        </div>
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Atasan</div>
            <div id="detail_atasan" class="text-slate-700 font-medium">-</div>
        </div>
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">No. HP</div>
            <div id="detail_nohp" class="text-slate-700 font-medium">-</div>
        </div>
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Jatah Cuti</div>
            <div id="detail_jatah" class="text-slate-700 font-medium">-</div>
        </div>
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Tanggal Masuk</div>
            <div id="detail_masuk" class="text-slate-700 font-medium">-</div>
        </div>
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Tanggal Keluar</div>
            <div id="detail_keluar" class="text-slate-700 font-medium">-</div>
        </div>
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Masa Kerja</div>
            <div id="detail_masa" class="text-slate-700 font-medium">-</div>
        </div>
        <div>
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Tanggal Lahir</div>
            <div id="detail_lahir" class="text-slate-700 font-medium">-</div>
        </div>
    </div>
</x-admin.modal>

@endsection

@php
    $karyawanJson = $karyawan
        ->map(
            fn($k) => [
                'nik' => $k->nik,
                'nama_lengkap' => $k->nama_lengkap,
                'posisi' => $k->posisi,
                'jabatan' => $k->jabatan,
                'role_approved' => $k->role_approved,
                'atasan_nik' => $k->atasan_nik,
                'atasan_nama' => $k->atasan?->nama_lengkap,
                'unit' => $k->unit,
                'no_hp' => $k->no_hp,
                'jatah_cuti' => $k->jatah_cuti,
                'foto' => $k->foto,
                'tanggal_masuk' => $k->tanggal_masuk?->format('Y-m-d'),
                'tanggal_keluar' => $k->tanggal_keluar?->format('Y-m-d'),
                'tanggal_lahir' => $k->tanggal_lahir?->format('Y-m-d'),
                'masa_kerja' => $k->masa_kerja_karyawan,
                'status_cuti' => $k->status_cuti,
                'page' => request()->get('page', 1),
            ],
        )
        ->toJson();
@endphp

@php
    $karyawanRestore = $errors->any()
        ? [
            'mode' => request()->is('karyawan/*/update') ? 'update' : 'store',
            'nik' => request()->route('nik'),
            'page' => request()->get('page', 1),
            'errors' => collect($errors->keys())
                ->mapWithKeys(fn ($key) => [$key => $errors->first($key)])
                ->toArray(),
            'messages' => $errors->all(),
        ]
        : null;
@endphp

@push('myscript')
<script>
    document.addEventListener('DOMContentLoaded', function() {

        var karyawanData = {!! $karyawanJson !!};
        var karyawanRestore = {!! json_encode($karyawanRestore) !!};
        var formTpl = document.getElementById('formTemplate');
        var formContainer = document.getElementById('formContainer');

        function openModal() {
            window.dispatchEvent(new CustomEvent('open-modal-modal-karyawanform'));
        }

        // =====================================================
        // Toggle Password Visibility
        // =====================================================
        window.togglePassword = function(inputId, btn) {
            var input = document.getElementById(inputId);
            if (!input) return;
            var eyeOpen = btn.querySelector('.eye-open');
            var eyeClosed = btn.querySelector('.eye-closed');
            if (input.type === 'password') {
                input.type = 'text';
                eyeOpen.style.display = 'none';
                eyeClosed.style.display = '';
            } else {
                input.type = 'password';
                eyeOpen.style.display = '';
                eyeClosed.style.display = 'none';
            }
        };

        // =====================================================
        // Tambah Karyawan — clone form kosong
        // =====================================================
        // Masa Kerja & Status Cuti (otomatis) — preview pada form tambah/edit
        function hitungMasaKerjaJS(tglMasuk, tglKeluar) {
            if (!tglMasuk) return { masa: '-', status: 'Belum Aktif' };
            var mulai = new Date(tglMasuk + 'T00:00:00');
            if (isNaN(mulai.getTime())) return { masa: '-', status: 'Belum Aktif' };
            var akhir = tglKeluar ? new Date(tglKeluar + 'T00:00:00') : new Date();
            if (isNaN(akhir.getTime())) akhir = new Date();
            var y = akhir.getFullYear() - mulai.getFullYear();
            var m = akhir.getMonth() - mulai.getMonth();
            var d = akhir.getDate() - mulai.getDate();
            if (d < 0) m -= 1;
            if (m < 0) { y -= 1; m += 12; }
            if (y < 0) return { masa: '-', status: 'Belum Aktif' };
            var masa = (y > 0 && m > 0) ? (y + ' Tahun ' + m + ' Bulan')
                : (y > 0 ? (y + ' Tahun') : (m + ' Bulan'));
            return { masa: masa, status: y >= 1 ? 'Aktif' : 'Belum Aktif' };
        }

        function updateMasaKerjaPreview(form) {
            if (!form) return;
            var tglMasukEl = form.querySelector('[name="tanggal_masuk"]');
            var tglKeluarEl = form.querySelector('[name="tanggal_keluar"]');
            var hasil = hitungMasaKerjaJS(tglMasukEl ? tglMasukEl.value : '', tglKeluarEl ? tglKeluarEl.value : '');
            var elMasa = form.querySelector('#preview_masa_kerja');
            var elStatus = form.querySelector('#preview_status_cuti');
            if (elMasa) elMasa.textContent = hasil.masa;
            if (elStatus) {
                var aktif = hasil.status === 'Aktif';
                elStatus.innerHTML = '<span class="inline-flex items-center rounded-full ' +
                    (aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700') +
                    ' text-[10px] px-2 py-0.5 font-medium">' + hasil.status + '</span>';
            }
        }

        // Auto-fill jatah_cuti saat tanggal masuk/keluar diubah:
        // Aktif (masa kerja >= 1 tahun) -> 12, Belum Aktif -> 0.
        // Manual tetap menang sampai tanggal diubah lagi.
        function autoFillJatahCuti(form) {
            if (!form) return;
            var tglMasukEl = form.querySelector('[name="tanggal_masuk"]');
            var tglKeluarEl = form.querySelector('[name="tanggal_keluar"]');
            var hasil = hitungMasaKerjaJS(tglMasukEl ? tglMasukEl.value : '', tglKeluarEl ? tglKeluarEl.value : '');
            var jatahEl = form.querySelector('[name="jatah_cuti"]');
            if (jatahEl) jatahEl.value = hasil.status === 'Aktif' ? 12 : 0;
        }

        formContainer.addEventListener('input', function(e) {
            if (e.target.matches('[name="tanggal_masuk"], [name="tanggal_keluar"]')) {
                updateMasaKerjaPreview(e.target.closest('form'));
                autoFillJatahCuti(e.target.closest('form'));
            }
        });
        formContainer.addEventListener('change', function(e) {
            if (e.target.matches('[name="tanggal_masuk"], [name="tanggal_keluar"]')) {
                updateMasaKerjaPreview(e.target.closest('form'));
                autoFillJatahCuti(e.target.closest('form'));
            }
        });

        document.getElementById('btnTambahkaryawan').addEventListener('click', function() {
            formContainer.innerHTML = '';
            formContainer.appendChild(formTpl.content.cloneNode(true));
            updateMasaKerjaPreview(formContainer.querySelector('form'));
            if (window.lucide) lucide.createIcons();
            openModal();
        });

        // =====================================================
        // Detail Karyawan — modal info lengkap + foto
        document.addEventListener('click', function(e) {
            var btn = e.target.closest('.detail-karyawan');
            if (!btn) return;
            e.preventDefault();

            var k = karyawanData.find(function(item) {
                return item.nik == btn.dataset.nik;
            });
            if (!k) return;

            var fmtTanggal = function(tgl) {
                if (!tgl) return '-';
                var d = new Date(tgl + 'T00:00:00');
                if (isNaN(d.getTime())) return tgl;
                var bln = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
                return d.getDate() + ' ' + bln[d.getMonth()] + ' ' + d.getFullYear();
            };
            var umur = null;
            if (k.tanggal_lahir) {
                var lahir = new Date(k.tanggal_lahir + 'T00:00:00');
                if (!isNaN(lahir.getTime())) {
                    var now = new Date();
                    umur = now.getFullYear() - lahir.getFullYear();
                    if (now.getMonth() < lahir.getMonth() ||
                        (now.getMonth() === lahir.getMonth() && now.getDate() < lahir.getDate())) {
                        umur -= 1;
                    }
                }
            }

            var img = document.getElementById('detail_foto');
            if (k.foto) {
                img.src = '{{ asset('storage/uploads/karyawan/') }}/' + k.foto;
                img.style.display = '';
            } else {
                img.removeAttribute('src');
                img.style.display = 'none';
            }

            document.getElementById('detail_nama').textContent = k.nama_lengkap || '-';
            document.getElementById('detail_nik').textContent = k.nik || '-';
            document.getElementById('detail_jabatan').textContent =
                (k.jabatan || '-') + (k.posisi ? ' · ' + k.posisi : '');
            document.getElementById('detail_posisi').textContent = k.posisi || '-';
            document.getElementById('detail_unit').textContent = k.unit || '-';
            document.getElementById('detail_role').textContent = k.role_approved || '-';
            document.getElementById('detail_atasan').textContent = k.atasan_nama || '-';
            document.getElementById('detail_nohp').textContent = k.no_hp || '-';
            document.getElementById('detail_jatah').textContent = (k.jatah_cuti != null ? k.jatah_cuti : '-') + ' hari';
            document.getElementById('detail_masuk').textContent = fmtTanggal(k.tanggal_masuk);
            document.getElementById('detail_keluar').textContent = k.tanggal_keluar ? fmtTanggal(k.tanggal_keluar) : '-';
            document.getElementById('detail_masa').textContent = k.masa_kerja || '-';
            document.getElementById('detail_lahir').textContent =
                fmtTanggal(k.tanggal_lahir) + (umur !== null && umur >= 0 ? ' (' + umur + ' th)' : '');

            var aktif = k.status_cuti === 'Aktif';
            document.getElementById('detail_status_cuti').innerHTML =
                '<span class="inline-flex items-center rounded-full ' +
                (aktif ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700') +
                ' text-[10px] px-2 py-0.5 font-medium">' + (k.status_cuti || 'Belum Aktif') + '</span>';

            // Badge "Ulang Tahun" bila bulan ini
            var ultahEl = document.getElementById('detail_ultah');
            var ultahBulanIni = false;
            if (k.tanggal_lahir) {
                var lahirBulan = new Date(k.tanggal_lahir + 'T00:00:00');
                ultahBulanIni = !isNaN(lahirBulan.getTime()) && lahirBulan.getMonth() === new Date().getMonth();
            }
            ultahEl.style.display = ultahBulanIni ? '' : 'none';

            window.dispatchEvent(new CustomEvent('open-modal-modal-detailkaryawan'));
        });

        // Edit Karyawan — clone + populate dari JSON
        // =====================================================
        document.querySelector('tbody').addEventListener('click', function(e) {
            var editBtn = e.target.closest('.edit');
            if (!editBtn) return;
            e.preventDefault();

            var nik = editBtn.getAttribute('nik');
            var k = karyawanData.find(function(item) {
                return item.nik == nik;
            });
            if (!k) return;

            var clone = formTpl.content.cloneNode(true);
            var form = clone.querySelector('form');

            form.action = '/karyawan/' + k.nik + '/update';
            var nikInput = form.querySelector('[name="nik"]');
            nikInput.value = k.nik;
            form.querySelector('[name="nama_lengkap"]').value = k.nama_lengkap;
            form.querySelector('[name="posisi"]').value = k.posisi;
            form.querySelector('[name="jabatan"]').value = k.jabatan || '';
            form.querySelector('[name="unit"]').value = k.unit || '';
            form.querySelector('[name="role_approved"]').value = k.role_approved || '';
            form.querySelector('[name="no_hp"]').value = k.no_hp;
            var jatahCutiInput = form.querySelector('[name="jatah_cuti"]');
            if (jatahCutiInput) jatahCutiInput.value = k.jatah_cuti ?? 12;
            var tglMasukInput = form.querySelector('[name="tanggal_masuk"]');
            if (tglMasukInput) tglMasukInput.value = k.tanggal_masuk || '';
            var tglKeluarInput = form.querySelector('[name="tanggal_keluar"]');
            if (tglKeluarInput) tglKeluarInput.value = k.tanggal_keluar || '';
            var tglLahirInput = form.querySelector('[name="tanggal_lahir"]');
            if (tglLahirInput) tglLahirInput.value = k.tanggal_lahir || '';
            updateMasaKerjaPreview(form);
            form.querySelector('[name="password"]').placeholder = 'Kosongkan jika tidak diubah';
            form.querySelector('[name="password"]').removeAttribute('required');

            var fotoLama = form.querySelector('[name="foto_lama"]');
            if (fotoLama) fotoLama.value = k.foto;

            var cropPreview = form.querySelector('#crop-preview-foto');
            var cropPreviewImg = form.querySelector('#crop-preview-foto-img');
            var cropBtnText = form.querySelector('[data-crop-btn-text="foto"]');
            if (cropPreview && cropPreviewImg) {
                if (k.foto) {
                    cropPreviewImg.src = '{{ asset('storage/uploads/karyawan/') }}/' + k.foto;
                    cropPreview.style.display = '';
                    if (cropBtnText) cropBtnText.textContent = 'Ganti Foto';
                } else {
                    cropPreviewImg.src = '';
                    cropPreview.style.display = 'none';
                    if (cropBtnText) cropBtnText.textContent = 'Pilih Foto';
                }
            }

            var btn = form.querySelector('button[type="submit"]');
            btn.innerHTML = '<i data-lucide="save" style="width:16px;height:16px;"></i> Perbarui Data';

            formContainer.innerHTML = '';
            formContainer.appendChild(clone);
            if (window.lucide) lucide.createIcons();

            function dispatchSetValue(name, val) {
                formContainer.dispatchEvent(new CustomEvent('set-value', {
                    detail: {
                        name: name,
                        value: val
                    },
                    bubbles: true
                }));
            }

            function dispatchChangeEvent(name) {
                var el = formContainer.querySelector('[name="' + name + '"]');
                if (el) el.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
            }

            setTimeout(function() {
                dispatchSetValue('jabatan', k.jabatan || '');
                setTimeout(function() {
                    dispatchChangeEvent('jabatan');
                    setTimeout(function() {
                        if (k.role_approved) {
                            dispatchSetValue('role_approved', k.role_approved);
                            setTimeout(function() {
                                fetchAtasanForEdit(k.role_approved, k
                                    .atasan_nik, k.nik);
                            }, 30);
                        }
                        dispatchSetValue('unit', k.unit || '');
                    }, 30);
                }, 30);
            }, 30);

            openModal();
        });

        // =====================================================
        // Fetch Atasan untuk Edit Mode
        // =====================================================
        function fetchAtasanForEdit(roleApproved, targetAtasanNik, excludeNik) {
            if (!roleApproved || roleApproved === 'Direktur') return;
            var owner = karyawanData.find(function(item) {
                return item.nik === excludeNik;
            });
            fetch('/karyawan/get-atasan?role_approved=' + encodeURIComponent(roleApproved) +
                '&exclude_nik=' + encodeURIComponent(excludeNik), {
                    credentials: 'same-origin'
                }).then(function(r) {
                return r.json();
            }).then(function(res) {
                var atasanMap = {
                    "Staff": "SPV",
                    "SPV": "Manager",
                    "Manager": "GM",
                    "GM": "Direktur",
                    "Direktur": ""
                };
                var target = atasanMap[roleApproved] || '';
                var options = [{
                    value: '',
                    label: 'Pilih Atasan (' + target + ')'
                }];
                res.forEach(function(item) {
                    options.push({
                        value: item.nik,
                        label: item.nama_lengkap + ' (' + item.jabatan + ' - ' + item
                            .posisi + ')'
                    });
                });
                if (targetAtasanNik && owner && owner.atasan_nama &&
                    !options.some(function(o) { return String(o.value) === String(targetAtasanNik); })) {
                    options.push({
                        value: targetAtasanNik,
                        label: owner.atasan_nama + ' (atasan saat ini)'
                    });
                }
                formContainer.dispatchEvent(new CustomEvent('options-updated', {
                    detail: {
                        name: 'atasan_nik',
                        options: options,
                        keepValue: true
                    },
                    bubbles: true
                }));
                setTimeout(function() {
                    formContainer.dispatchEvent(new CustomEvent('set-value', {
                        detail: {
                            name: 'atasan_nik',
                            value: targetAtasanNik || ''
                        },
                        bubbles: true
                    }));
                }, 30);
                var wrapper = document.getElementById('atasan-wrapper');
                if (wrapper) wrapper.style.display = '';
            });
        }

        // =====================================================
        // Restore Form + Toast Error Saat Validasi Gagal
        // =====================================================
        function restoreFormFromErrors() {
            if (!karyawanRestore || !karyawanRestore.messages || !karyawanRestore.messages.length) return;

            var isUpdate = karyawanRestore.mode === 'update';
            var clone = formTpl.content.cloneNode(true);
            var form = clone.querySelector('form');

            if (isUpdate) {
                form.action = '/karyawan/' + karyawanRestore.nik + '/update';

                var pageInput = form.querySelector('[name="page"]');
                if (!pageInput) {
                    pageInput = document.createElement('input');
                    pageInput.type = 'hidden';
                    pageInput.name = 'page';
                    form.appendChild(pageInput);
                }
                pageInput.value = karyawanRestore.page || 1;

                var passwordInput = form.querySelector('[name="password"]');
                if (passwordInput) {
                    passwordInput.placeholder = 'Kosongkan jika tidak diubah';
                    passwordInput.removeAttribute('required');
                }

                var btn = form.querySelector('button[type="submit"]');
                if (btn) {
                    btn.innerHTML = '<i data-lucide="save" style="width:16px;height:16px;"></i> Perbarui Data';
                }
            }

            formContainer.innerHTML = '';
            formContainer.appendChild(clone);
            if (window.lucide) lucide.createIcons();

            var formLive = formContainer.querySelector('form');
            var fieldErrors = karyawanRestore.errors || {};

            // Sorot field yang bermasalah
            Object.keys(fieldErrors).forEach(function(name) {
                var el = formLive.querySelector('[name="' + name + '"]');
                if (!el || el.type === 'file') return;

                if (el.type === 'hidden') {
                    // x-admin.select: kontrol tampilan adalah tombol di dalam .relative
                    var btn = el.parentElement.querySelector('.relative > button');
                    if (btn) {
                        btn.classList.remove('border-slate-300');
                        btn.classList.add('border-red-400');
                    }
                } else {
                    el.classList.remove('border-slate-300');
                    el.classList.add('border-red-400');
                }
            });

            // Buka wrapper Role Approved & Atasan, lalu isi ulang opsi atasan via AJAX.
            // Nilai diambil dulu sebelum change jabatan, karena cascade meresetnya.
            var roleInput = formLive.querySelector('[name="role_approved"]');
            var atasanInput = formLive.querySelector('[name="atasan_nik"]');
            var nikInput = formLive.querySelector('[name="nik"]');
            var roleApproved = roleInput ? roleInput.value : '';
            var atasanNik = atasanInput ? atasanInput.value : '';
            var nikValue = nikInput ? nikInput.value : '';

            var jabatanInput = formLive.querySelector('[name="jabatan"]');
            if (jabatanInput && jabatanInput.value) {
                jabatanInput.dispatchEvent(new Event('change', { bubbles: true }));
            }

            if (roleApproved) {
                setTimeout(function() {
                    formContainer.dispatchEvent(new CustomEvent('set-value', {
                        detail: { name: 'role_approved', value: roleApproved },
                        bubbles: true
                    }));
                    setTimeout(function() {
                        if (roleInput) roleInput.dispatchEvent(new Event('change', { bubbles: true }));
                        setTimeout(function() {
                            fetchAtasanForEdit(roleApproved, atasanNik, nikValue);
                        }, 30);
                    }, 30);
                }, 30);
            }

            // Toast detail tiap error
            if (window.showToast) {
                karyawanRestore.messages.forEach(function(msg) {
                    window.showToast('error', msg);
                });
            }

            openModal();
        }

        // =====================================================
        // Cascading: Jabatan → Role Approved
        // =====================================================
        formContainer.addEventListener('change', function(e) {
            if (e.target && e.target.name === 'jabatan') {
                var jabatan = e.target.value;
                var form = e.target.closest('form');
                var roleWrapper = form.querySelector('#role-approved-wrapper');
                var atasanWrapper = form.querySelector('#atasan-wrapper');

                if (jabatan === '') {
                    roleWrapper.style.display = 'none';
                    atasanWrapper.style.display = 'none';
                    formContainer.dispatchEvent(new CustomEvent('set-value', {
                        detail: {
                            name: 'role_approved',
                            value: ''
                        },
                        bubbles: true
                    }));
                    formContainer.dispatchEvent(new CustomEvent('options-updated', {
                        detail: {
                            name: 'atasan_nik',
                            options: [{
                                value: '',
                                label: 'Pilih Atasan'
                            }]
                        },
                        bubbles: true
                    }));
                    formContainer.dispatchEvent(new CustomEvent('set-value', {
                        detail: {
                            name: 'atasan_nik',
                            value: ''
                        },
                        bubbles: true
                    }));
                    return;
                }
                roleWrapper.style.display = '';
                atasanWrapper.style.display = 'none';
                formContainer.dispatchEvent(new CustomEvent('set-value', {
                    detail: {
                        name: 'role_approved',
                        value: ''
                    },
                    bubbles: true
                }));
                formContainer.dispatchEvent(new CustomEvent('options-updated', {
                    detail: {
                        name: 'atasan_nik',
                        options: [{
                            value: '',
                            label: 'Pilih Atasan'
                        }]
                    },
                    bubbles: true
                }));
                formContainer.dispatchEvent(new CustomEvent('set-value', {
                    detail: {
                        name: 'atasan_nik',
                        value: ''
                    },
                    bubbles: true
                }));
            }
        });

        // =====================================================
        // Cascading: Role Approved → Atasan (via AJAX)
        // =====================================================
        formContainer.addEventListener('change', function(e) {
            if (e.target && e.target.name === 'role_approved') {
                var roleApproved = e.target.value;
                var form = e.target.closest('form');
                var wrapper = form.querySelector('#atasan-wrapper');
                var nikInput = form.querySelector('[name="nik"]');
                var excludeNik = nikInput ? nikInput.value : '';

                if (!roleApproved || roleApproved === '' || roleApproved === 'Direktur') {
                    wrapper.style.display = 'none';
                    formContainer.dispatchEvent(new CustomEvent('options-updated', {
                        detail: {
                            name: 'atasan_nik',
                            options: [{
                                value: '',
                                label: 'Pilih Atasan'
                            }]
                        },
                        bubbles: true
                    }));
                    formContainer.dispatchEvent(new CustomEvent('set-value', {
                        detail: {
                            name: 'atasan_nik',
                            value: ''
                        },
                        bubbles: true
                    }));
                    return;
                }
                fetch('/karyawan/get-atasan?role_approved=' + encodeURIComponent(roleApproved) +
                    '&exclude_nik=' + encodeURIComponent(excludeNik), {
                        credentials: 'same-origin'
                    }).then(function(r) {
                    return r.json();
                }).then(function(res) {
                    var atasanMap = {
                        "Staff": "SPV",
                        "SPV": "Manager",
                        "Manager": "GM",
                        "GM": "Direktur",
                        "Direktur": ""
                    };
                    var target = atasanMap[roleApproved] || '';
                    var options = [{
                        value: '',
                        label: 'Pilih Atasan (' + target + ')'
                    }];
                    res.forEach(function(k) {
                        options.push({
                            value: k.nik,
                            label: k.nama_lengkap + ' (' + k.jabatan + ' - ' + k
                                .posisi + ')'
                        });
                    });
                    formContainer.dispatchEvent(new CustomEvent('options-updated', {
                        detail: {
                            name: 'atasan_nik',
                            options: options
                        },
                        bubbles: true
                    }));
                    wrapper.style.display = '';
                });
            }
        });

        // =====================================================
        // Preview Foto
        // =====================================================
        document.addEventListener('click', function(e) {
            var fotoEl = e.target.closest('.foto-karyawan');
            if (!fotoEl) return;

            Swal.fire({
                imageUrl: fotoEl.getAttribute('src'),
                imageAlt: "Foto Karyawan",
                showConfirmButton: false,
                showCloseButton: true,
                width: "520px",
                backdrop: false
            });
        });

        // =====================================================
        // Delete Karyawan
        // =====================================================
        document.addEventListener('click', function(e) {
            var deleteBtn = e.target.closest('.delete-confirm');
            if (!deleteBtn) return;
            e.preventDefault();

            var form = deleteBtn.closest('form');

            Swal.fire({
                title: "Yakin data ini akan dihapus?",
                text: "Data karyawan beserta riwayat presensinya akan dihapus permanen.",
                icon: "warning",
                showCancelButton: true,
                confirmButtonColor: "#3085d6",
                cancelButtonColor: "#d33",
                confirmButtonText: "Hapus Data",
                cancelButtonText: "Batal",
                backdrop: false
            }).then(function(result) {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });

        // =====================================================
        // Validasi Form Submit (delegation)
        // =====================================================
        formContainer.addEventListener('submit', function(e) {
            var form = e.target;
            var nik = form.querySelector('[name="nik"]').value;
            var nama = form.querySelector('[name="nama_lengkap"]').value;
            var jabatan = form.querySelector('[name="jabatan"]').value;
            var posisi = form.querySelector('[name="posisi"]').value;
            var unit = form.querySelector('[name="unit"]').value;
            var no_hp = form.querySelector('[name="no_hp"]').value;

            if (!nik) {
                e.preventDefault();
                Swal.fire({
                    icon: "warning",
                    title: "Oops...",
                    text: "NIK tidak boleh kosong.",
                    backdrop: false
                });
                form.querySelector('[name="nik"]').focus();
                return;
            }
            if (!nama) {
                e.preventDefault();
                Swal.fire({
                    icon: "warning",
                    title: "Oops...",
                    text: "Nama lengkap tidak boleh kosong.",
                    backdrop: false
                });
                form.querySelector('[name="nama_lengkap"]').focus();
                return;
            }
            if (!jabatan) {
                e.preventDefault();
                Swal.fire({
                    icon: "warning",
                    title: "Oops...",
                    text: "Jabatan tidak boleh kosong.",
                    backdrop: false
                });
                form.querySelector('[name="jabatan"]').focus();
                return;
            }
            if (!posisi) {
                e.preventDefault();
                Swal.fire({
                    icon: "warning",
                    title: "Oops...",
                    text: "Posisi harus diisi.",
                    backdrop: false
                });
                form.querySelector('[name="posisi"]').focus();
                return;
            }
            if (!unit) {
                e.preventDefault();
                Swal.fire({
                    icon: "warning",
                    title: "Oops...",
                    text: "Unit perusahaan harus dipilih.",
                    backdrop: false
                });
                form.querySelector('[name="unit"]').focus();
                return;
            }
            if (!no_hp) {
                e.preventDefault();
                Swal.fire({
                    icon: "warning",
                    title: "Oops...",
                    text: "Nomor HP tidak boleh kosong.",
                    backdrop: false
                });
                form.querySelector('[name="no_hp"]').focus();
                return;
            }
            var password = form.querySelector('[name="password"]');
            if (password && password.required && !password.value) {
                e.preventDefault();
                Swal.fire({
                    icon: "warning",
                    title: "Oops...",
                    text: "Password tidak boleh kosong.",
                    backdrop: false
                });
                password.focus();
                return;
            }
        });

        // =====================================================
        // Jika server menolak (validasi gagal) → buka lagi form
        // =====================================================
        restoreFormFromErrors();

        // =====================================================
        // Image Crop — Event Delegation
        // =====================================================
        (function() {
            var cropInstances = {};

            function getOrCreateCropper(id, imgSrc, aspectRatio) {
                var imgEl = document.getElementById('crop-img-' + id);
                if (!imgEl) return null;
                imgEl.src = imgSrc;

                if (cropInstances[id]) {
                    cropInstances[id].destroy();
                }

                cropInstances[id] = new Cropper(imgEl, {
                    viewMode: 1,
                    aspectRatio: aspectRatio || 1,
                    autoCropArea: 1,
                    responsive: true,
                    background: false,
                    guides: false,
                    center: true,
                    highlight: false,
                    cropBoxMovable: true,
                    cropBoxResizable: true,
                });

                return cropInstances[id];
            }

            function openModal(id) {
                var modal = document.getElementById('crop-modal-' + id);
                if (modal) {
                    modal.style.display = 'flex';
                    document.body.style.overflow = 'hidden';
                }
            }

            function closeModal(id, keepFile) {
                var modal = document.getElementById('crop-modal-' + id);
                if (modal) {
                    modal.style.display = 'none';
                    document.body.style.overflow = '';
                }
                if (cropInstances[id]) {
                    cropInstances[id].destroy();
                    cropInstances[id] = null;
                }
                if (!keepFile) {
                    var fi = document.getElementById('crop-input-' + id);
                    if (fi) fi.value = '';
                }
            }

            function saveCrop(id) {
                var inst = cropInstances[id];
                if (!inst) return;

                var canvas = inst.getCroppedCanvas({
                    width: 800,
                    height: 800
                });
                canvas.toBlob(function(blob) {
                    if (!blob) return;

                    var file = new File([blob], 'cropped-foto.webp', {
                        type: 'image/webp'
                    });
                    var dt = new DataTransfer();
                    dt.items.add(file);
                    var fi = document.getElementById('crop-input-' + id);
                    if (fi) fi.files = dt.files;

                    var preview = document.getElementById('crop-preview-' + id);
                    var previewImg = document.getElementById('crop-preview-' + id + '-img');
                    if (preview && previewImg) {
                        previewImg.src = URL.createObjectURL(blob);
                        preview.style.display = '';
                        previewImg.onload = function() {
                            URL.revokeObjectURL(previewImg.src);
                        };
                    }

                    var btnText = document.querySelector('[data-crop-btn-text="' + id + '"]');
                    if (btnText) btnText.textContent = 'Ganti Foto';

                    closeModal(id, true);
                }, 'image/webp', 0.9);
            }

            function resetCrop(id) {
                var fi = document.getElementById('crop-input-' + id);
                if (fi) fi.value = '';
                var preview = document.getElementById('crop-preview-' + id);
                var previewImg = document.getElementById('crop-preview-' + id + '-img');
                if (preview && previewImg) {
                    previewImg.src = '';
                    preview.style.display = 'none';
                }
                var btnText = document.querySelector('[data-crop-btn-text="' + id + '"]');
                if (btnText) btnText.textContent = 'Pilih Foto';
            }

            document.addEventListener('change', function(e) {
                var input = e.target.closest('[data-crop-input]');
                if (!input) return;
                var id = input.getAttribute('data-crop-input');
                var file = input.files && input.files[0];
                if (!file) return;

                var reader = new FileReader();
                reader.onload = function(ev) {
                    var img = document.getElementById('crop-img-' + id);
                    if (img) {
                        img.src = ev.target.result;
                        openModal(id);
                        getOrCreateCropper(id, ev.target.result, 1);
                    }
                };
                reader.readAsDataURL(file);
            });

            document.addEventListener('click', function(e) {
                var trigger = e.target.closest('[data-crop-trigger]');
                if (trigger) {
                    var id = trigger.getAttribute('data-crop-trigger');
                    var fi = document.getElementById('crop-input-' + id);
                    if (fi) fi.click();
                    return;
                }

                var cancel = e.target.closest('[data-crop-cancel]');
                if (cancel) {
                    closeModal(cancel.getAttribute('data-crop-cancel'));
                    return;
                }

                var save = e.target.closest('[data-crop-save]');
                if (save) {
                    saveCrop(save.getAttribute('data-crop-save'));
                    return;
                }

                var reset = e.target.closest('[data-crop-reset]');
                if (reset) {
                    resetCrop(reset.getAttribute('data-crop-reset'));
                    return;
                }
            }, true);
        })();

        if (window.lucide) lucide.createIcons();

    });
</script>
@endpush

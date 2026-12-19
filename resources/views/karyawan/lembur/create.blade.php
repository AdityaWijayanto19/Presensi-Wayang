@extends('layouts.presensi')

@section('header')
    <div class="appHeader bg-coklat text-light">
        <div class="left">
            <a href="/lembur" class="headerButton goBack">
                <i data-lucide="chevron-left"></i>
            </a>
        </div>
        <div class="pageTitle">Ajukan Lembur</div>
        <div class="right"></div>
    </div>
@endsection

@section('content')
    <div class="flex mt-[70px]" x-data="lemburForm()">
        <div class="w-full px-2">
            {{-- Profile Card --}}
            <div class="bg-white rounded-xl border border-[#f0ece8] p-4 mt-2">
                <div class="flex items-center gap-3">
                      @php
                            $pathFoto = \Illuminate\Support\Facades\Storage::url('uploads/karyawan/' . $karyawan->foto);
                        @endphp
                        @if ($karyawan->foto)
                            <div class="relative w-10 h-10 shrink-0">
                                <img src="{{ url($pathFoto) }}?v={{ time() }}"
                                    class="w-10 h-10 rounded-xl object-cover border border-[#f0ece8]"
                                    alt="{{ $karyawan->nama_lengkap }}"
                                    onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                <div class="w-10 h-10 rounded-xl bg-slate-100 border border-[#f0ece8] items-center justify-center absolute inset-0"
                                    style="display:none;">
                                    <i data-lucide="user" style="width:18px;height:18px;"></i>
                                </div>
                            </div>
                        @else
                            <div class="w-10 h-10 rounded-xl bg-slate-100 border border-[#f0ece8] flex items-center justify-center shrink-0">
                                <i data-lucide="user" style="width:18px;height:18px;"></i>
                            </div>
                        @endif
                    <div class="flex-1 min-w-0">
                        <div class="text-[14px] font-bold text-[#1c1917]">{{ $karyawan->nama_lengkap }}</div>
                        <div class="text-[12px] text-[#78716c]">{{ $karyawan->jabatan }} • {{ $karyawan->posisi ?? '-' }}</div>
                        <div class="text-[11px] text-[#a8a29e]">{{ $karyawan->unitperusahaan?->perusahaan ?? '-' }}</div>
                    </div>
                </div>
            </div>

            {{-- Error validasi server (sebelumnya senyap: submit gagal hanya "refresh") --}}
            @if ($errors->any())
                <div class="bg-rose-50 border border-rose-200 rounded-xl p-3 mt-2 flex gap-2.5">
                    <i data-lucide="alert-circle" class="text-rose-600 shrink-0 mt-0.5" style="width:18px;height:18px;"></i>
                    <div>
                        <p class="text-[12px] font-semibold text-rose-700">Pengajuan gagal dikirim</p>
                        <ul class="mt-1 space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li class="text-[11px] text-rose-600">{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            <form method="POST" action="/lembur/store" id="form_lembur" autocomplete="off">
                @csrf

                @php
                    $tglHariIni = now('Asia/Jakarta')->format('Y-m-d');
                    $tglBesok = now('Asia/Jakarta')->addDay()->format('Y-m-d');
                    $labelHariIni = now('Asia/Jakarta')->format('d M Y');
                    $labelBesok = now('Asia/Jakarta')->addDay()->format('d M Y');
                    $bolehHariIni = $canHariIni['can'] ?? false;
                    $bolehBesok = $canBesok['can'] ?? false;
                    $defaultTgl = $bolehHariIni ? $tglHariIni : $tglBesok;
                    $rencanaByTgl = [
                        $tglHariIni => $rencanaHariIni ?? ['jumlah' => 0, 'jam' => 0, 'formatted' => null],
                        $tglBesok => $rencanaBesok ?? ['jumlah' => 0, 'jam' => 0, 'formatted' => null],
                    ];
                @endphp

                {{-- Tanggal Lembur --}}
                <div class="form-group mt-3">
                    <label class="text-sm font-medium text-[#1c1917]">Tanggal Lembur</label>
                    <select name="tgl_lembur" id="tgl_lembur" x-model="tglLembur"
                            class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
                            required>
                        <option value="{{ $tglHariIni }}" {{ $bolehHariIni ? '' : 'disabled' }}>
                            Hari ini ({{ $labelHariIni }})
                        </option>
                        <option value="{{ $tglBesok }}" {{ $bolehBesok ? '' : 'disabled' }}>
                            Besok ({{ $labelBesok }})
                        </option>
                    </select>
                    <small class="text-[#a8a29e] text-[11px]">Lembur hanya bisa diajukan untuk hari ini atau besok. Tanggal lampau tidak diperkenankan. Untuk pengajuan <b>hari ini</b>, hanya pada pukul <b>00.01–17.30</b> atau <b>18.00–23.59</b>.</small>
                    @if (!$bolehHariIni && !empty($canHariIni['message']))
                        <small class="block text-rose-500 text-[11px]">Hari ini: {{ $canHariIni['message'] }}</small>
                    @endif
                    @if (!$bolehBesok && !empty($canBesok['message']))
                        <small class="block text-rose-500 text-[11px]">Besok: {{ $canBesok['message'] }}</small>
                    @endif
                </div>

                {{-- Info Sesi ke-2 & Prorate Harian --}}
                <div x-show="rencanaSekarang.jumlah > 0" x-cloak
                     class="mt-2 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                    <div class="flex items-start gap-2">
                        <i data-lucide="info" class="text-amber-500 shrink-0 mt-0.5" style="width:16px;height:16px;"></i>
                        <div class="text-[12px] text-amber-800 leading-relaxed">
                            <span class="font-semibold" x-text="'Sesi ke-' + (rencanaSekarang.jumlah + 1) + ' lembur'"></span>
                            — sudah ada <span x-text="rencanaSekarang.jumlah"></span> lembur
                            (<span x-text="rencanaSekarang.formatted || '-'"></span>) pada tanggal ini.
                            Total lembur dalam 1 hari yang melebihi 5 jam akan dihitung <b>Prorate</b>.
                        </div>
                    </div>
                </div>

                {{-- Durasi Lembur --}}
                <div class="form-group mt-2">
                    <label class="text-sm font-medium text-[#1c1917]">Durasi Lembur <span class="text-red-500">*</span></label>
                    <select name="durasi_jam" id="durasi_jam" x-model="durasi"
                            class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
                            required>
                        <option value="">Pilih durasi</option>
                        <option value="1">1 jam</option>
                        <option value="1.5">1,5 jam</option>
                        <option value="2">2 jam</option>
                        <option value="2.5">2,5 jam</option>
                        <option value="3">3 jam</option>
                        <option value="3.5">3,5 jam</option>
                        <option value="4">4 jam</option>
                        <option value="4.5">4,5 jam</option>
                        <option value="5">5 jam</option>
                        <option value="prorate">Prorate</option>
                    </select>
                </div>

                {{-- Rencana Jam Mulai --}}
                <div class="form-group mt-2">
                    <label class="text-sm font-medium text-[#1c1917]">Rencana Jam Mulai <span class="text-red-500">*</span></label>
                    <input type="time" name="jam_mulai" id="jam_mulai" x-model="jamMulai"
                           class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
                           required step="60">
                    <small class="text-[#a8a29e] text-[11px]">Menit bebas, misal 18:45. Jam selesai dihitung otomatis dari jam mulai + durasi.</small>
                </div>

                {{-- Rencana Jam Selesai (Otomatis) --}}
                <div class="form-group mt-2">
                    <label class="text-sm font-medium text-[#1c1917]">Rencana Jam Selesai</label>
                    <input type="text" class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm bg-gray-100"
                           :value="jamSelesai" readonly tabindex="-1">
                    <small class="text-[#a8a29e] text-[11px]">Dihitung otomatis dari jam mulai + durasi. Prorate menyesuaikan durasi aktual.</small>
                </div>

                {{-- Info Rencana --}}
                <div x-show="durasi && jamMulai" x-cloak class="mt-2 bg-blue-50 border border-blue-200 rounded-lg px-3 py-2">
                    <div class="flex items-center gap-2">
                        <i data-lucide="clock" class="text-blue-500 shrink-0" style="width:16px;height:16px;"></i>
                        <span class="text-[12px] text-blue-700 font-medium" x-text="infoText + infoProrateHarian"></span>
                    </div>
                </div>

                {{-- Keterangan --}}
                <div class="form-group mt-2">
                    <label class="text-sm font-medium text-[#1c1917]">Keterangan <span class="text-red-500">*</span></label>
                    <textarea name="keterangan" id="keterangan" rows="4" maxlength="1000"
                              class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
                              placeholder="Jelaskan alasan lembur..." required minlength="5">{{ old('keterangan') }}</textarea>
                    <small class="text-[#a8a29e] text-[11px]">Min. 5 karakter, maks. 1000 karakter.</small>
                </div>

                {{-- Submit --}}
                <div class="form-group mt-3">
                    <button class="btn btn-primary w-full">Kirim Pengajuan Lembur</button>
                </div>
            </form>
        </div>
    </div>

@endsection

@push('myscript')
<script>
    // Sumber tunggal perhitungan — dipakai oleh getter Alpine DAN handler submit,
    // supaya isi dialog konfirmasi selalu identik dengan kotak "Rencana Jam Selesai".
    var rencanaByTgl = @json($rencanaByTgl);

    function hitungJamSelesai(jamMulai, durasi) {
        if (!durasi || !jamMulai) return '-';
        if (durasi === 'prorate') return 'Menyesuaikan';
        const [h, m] = jamMulai.split(':').map(Number);
        const totalMenit = h * 60 + m + (parseFloat(durasi) * 60);
        const jam = Math.floor(totalMenit / 60) % 24;
        const menit = totalMenit % 60;
        return String(jam).padStart(2, '0') + ':' + String(menit).padStart(2, '0');
    }

    function hitungInfoProrate(tglLembur, durasi) {
        if (!durasi) return '';
        const rencana = rencanaByTgl[tglLembur] || { jumlah: 0, jam: 0, formatted: null };
        const total = (rencana.jam || 0) + (durasi === 'prorate' ? 5.5 : parseFloat(durasi));
        if (total <= 5) return '';
        return ' Total gabungan lembur hari ini ' + total.toFixed(1).replace('.', ',') + ' jam (melebihi 5 jam) — akan dihitung Prorate.';
    }

    function lemburForm() {
        return {
            tglLembur: '{{ $defaultTgl }}',
            durasi: '',
            jamMulai: '',
            rencanaMap: rencanaByTgl,
            get isProrate() {
                return this.durasi === 'prorate';
            },
            get rencanaSekarang() {
                return this.rencanaMap[this.tglLembur] || { jumlah: 0, jam: 0, formatted: null };
            },
            get totalRencanaHarian() {
                if (!this.durasi) return null;
                const tambahan = this.isProrate ? 5.5 : parseFloat(this.durasi);
                return ((this.rencanaSekarang.jam || 0) + tambahan).toFixed(1).replace('.', ',');
            },
            get infoProrateHarian() {
                return hitungInfoProrate(this.tglLembur, this.durasi);
            },
            get jamSelesai() {
                return hitungJamSelesai(this.jamMulai, this.durasi);
            },
            get infoText() {
                if (!this.durasi || !this.jamMulai) return '';
                if (this.isProrate) {
                    return 'Lembur Prorate: ' + this.jamMulai + ' - Menyesuaikan';
                }
                const durasiLabel = this.durasi.replace('.', ',');
                return 'Lembur ' + durasiLabel + ' jam: ' + this.jamMulai + ' - ' + this.jamSelesai;
            }
        };
    }

    document.addEventListener('DOMContentLoaded', function () {
        var jamMulaiInput = document.getElementById('jam_mulai');
        if (jamMulaiInput) {
            var openPicker = function () {
                if (typeof this.showPicker === 'function') {
                    try { this.showPicker(); } catch (e) {}
                }
            };
            jamMulaiInput.addEventListener('click', openPicker);
            jamMulaiInput.addEventListener('focus', openPicker);
        }

        document.getElementById('form_lembur').addEventListener('submit', function (e) {
            e.preventDefault();

            var keterangan = document.getElementById('keterangan').value.trim();
            var durasi = document.getElementById('durasi_jam').value;
            var jamMulai = document.getElementById('jam_mulai').value;
            var tglSelect = document.getElementById('tgl_lembur');
            var tglLembur = tglSelect ? tglSelect.value : '';
            var tglLabel = tglSelect && tglSelect.selectedOptions[0] ? tglSelect.selectedOptions[0].textContent.trim() : tglLembur;

            if (!tglLembur) {
                Swal.fire({ title: 'Error!', icon: 'warning', text: 'Tanggal lembur wajib dipilih!', confirmButtonColor: '#7a5234' });
                return false;
            }

            if (!durasi) {
                Swal.fire({ title: 'Error!', icon: 'warning', text: 'Durasi lembur wajib dipilih!', confirmButtonColor: '#7a5234' });
                return false;
            }

            if (!jamMulai) {
                Swal.fire({ title: 'Error!', icon: 'warning', text: 'Rencana jam mulai wajib diisi!', confirmButtonColor: '#7a5234' });
                return false;
            }

            if (keterangan.length < 5) {
                Swal.fire({ title: 'Error!', icon: 'warning', text: 'Keterangan minimal 5 karakter!', confirmButtonColor: '#7a5234' });
                return false;
            }

            var durasiLabel = durasi === 'prorate' ? 'Prorate' : durasi.replace('.', ',');
            // Hitung langsung via fungsi bersama (tanpa lookup Alpine) supaya
            // dialog konfirmasi selalu sama dengan kotak "Rencana Jam Selesai".
            var jamSelesai = hitungJamSelesai(jamMulai, durasi) || '-';
            var durasiText = durasi === 'prorate' ? 'Prorate' : durasiLabel + ' jam';

            var prorateNote = hitungInfoProrate(tglLembur, durasi);

            Swal.fire({
                title: 'Kirim Pengajuan Lembur?',
                html: 'Lembur <b>' + durasiText + '</b> pada <b>' + tglLabel + '</b> pukul <b>' + jamMulai + ' - ' + jamSelesai + '</b>'
                    + (prorateNote ? '<br><span class="text-amber-600 text-[12px]">' + prorateNote + '</span>' : ''),
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#7a5234',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Ya, Kirim!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) { document.getElementById('form_lembur').submit(); }
            });
        });
    });
</script>
@endpush

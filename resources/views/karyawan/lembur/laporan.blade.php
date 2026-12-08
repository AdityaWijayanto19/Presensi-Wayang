@extends('layouts.presensi')

@section('header')
    <div class="appHeader bg-coklat text-light">
        <div class="left">
            @php
                // Balik ke halaman foto hanya saat status Disetujui. Untuk jalur
                // "upload_laporan" (dan Unpaid), halaman foto menolak — arahkan ke
                // daftar lembur supaya tombol back tidak memicu redirect error.
                $statusKartu = $data->lembur->status instanceof \App\Enums\LemburStatus
                    ? $data->lembur->status->value
                    : $data->lembur->status;
            @endphp
            <a href="{{ $statusKartu === 'approved' ? '/lembur/' . $data->lembur->id . '/foto' : '/lembur' }}" class="headerButton goBack">
                <i data-lucide="chevron-left"></i>
            </a>
        </div>
        <div class="pageTitle">{{ $isEdit ?? false ? 'Edit Laporan Lembur' : 'Laporan Lembur' }}</div>
        <div class="right"></div>
    </div>
@endsection

@section('content')
    @php
        $lembur = $data->lembur;
        $tglLembur = $lembur->tgl_lembur instanceof \Carbon\Carbon ? $lembur->tgl_lembur->format('d M Y') : $lembur->tgl_lembur;

        // Batas ukuran upload dari php.ini (upload_max_filesize / post_max_size) untuk
        // validasi client-side. Tanpa ini, total foto yang kelewat post_max_size dibuang
        // PHP sebelum masuk Laravel sehingga submit gagal tanpa pesan.
        $parseIniSize = function ($value): int {
            $value = trim((string) $value);
            $unit = strtolower(substr($value, -1));
            $num = (float) $value;

            return (int) $num * match ($unit) {
                'g' => 1073741824,
                'm' => 1048576,
                'k' => 1024,
                default => 1,
            };
        };
        $maxPostBytes = max(2 * 1048576, $parseIniSize(ini_get('post_max_size')) - 2 * 1048576);
    @endphp

    <div class="flex mt-[70px]">
        <div class="w-full px-3">
            {{-- Info Lembur --}}
            <div class="bg-white rounded-xl border border-[#f0ece8] p-4 mt-2">
                <div class="text-[13px] font-bold text-[#1c1917]">Info Lembur</div>
                <div class="mt-2 space-y-1">
                    <div class="flex justify-between text-[12px]">
                        <span class="text-[#78716c]">Tanggal</span>
                        <span class="font-medium text-[#1c1917]">{{ $tglLembur }}</span>
                    </div>
                    <div class="flex justify-between text-[12px]">
                        <span class="text-[#78716c]">Durasi</span>
                        <span class="font-medium text-[#1c1917]">{{ $data->durasi_formatted }}</span>
                    </div>
                    @if (($data->jumlah_sesi_harian ?? 1) > 1)
                        <div class="flex justify-between text-[12px]">
                            <span class="text-[#78716c]">Total Hari Ini ({{ $data->jumlah_sesi_harian }} sesi)</span>
                            <span class="font-medium {{ ($data->is_prorate_harian ?? false) ? 'text-amber-600' : 'text-[#1c1917]' }}">
                                {{ $data->durasi_harian_formatted ?? '-' }}{{ ($data->is_prorate_harian ?? false) ? ' (Prorate)' : '' }}
                            </span>
                        </div>
                    @endif
                    <div class="flex justify-between text-[12px]">
                        <span class="text-[#78716c]">Keterangan</span>
                        <span class="font-medium text-[#1c1917] text-right max-w-[200px]">{{ $lembur->keterangan ?? '-' }}</span>
                    </div>
                </div>
            </div>

            {{-- Foto Mulai & Selesai --}}
            <div class="grid grid-cols-2 gap-2 mt-2">
                @if (!empty($lembur->foto_mulai))
                    <div class="bg-white rounded-xl border border-[#f0ece8] p-2 text-center">
                        <div class="text-[10px] text-[#78716c] mb-1">Foto Mulai</div>
                        <img src="/presensi/showfilelembur/{{ $lembur->foto_mulai }}" class="w-full h-24 object-cover rounded-lg" alt="Mulai">
                        @if ($lembur->waktu_mulai)
                            <div class="text-[10px] text-[#a8a29e] mt-1">{{ $lembur->waktu_mulai->format('H:i') }} WIB</div>
                        @endif
                    </div>
                @endif
                @if (!empty($lembur->foto_selesai))
                    <div class="bg-white rounded-xl border border-[#f0ece8] p-2 text-center">
                        <div class="text-[10px] text-[#78716c] mb-1">Foto Selesai</div>
                        <img src="/presensi/showfilelembur/{{ $lembur->foto_selesai }}" class="w-full h-24 object-cover rounded-lg" alt="Selesai">
                        @if ($lembur->waktu_selesai)
                            <div class="text-[10px] text-[#a8a29e] mt-1">{{ $lembur->waktu_selesai->format('H:i') }} WIB</div>
                        @endif
                    </div>
                @endif
            </div>

            {{-- Error validasi server (sebelumnya senyap: submit gagal hanya "refresh") --}}
            @if ($errors->any())
                <div class="bg-rose-50 border border-rose-200 rounded-xl p-3 mt-3 flex gap-2.5">
                    <i data-lucide="alert-circle" class="text-rose-600 shrink-0 mt-0.5" style="width:18px;height:18px;"></i>
                    <div>
                        <p class="text-[12px] font-semibold text-rose-700">Laporan gagal dikirim</p>
                        <ul class="mt-1 space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li class="text-[11px] text-rose-600">{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            {{-- Form Laporan --}}
            <form method="POST" action="{{ $isEdit ?? false ? '/lembur/' . $lembur->id . '/laporan/update' : '/lembur/' . $lembur->id . '/laporan' }}" id="form_laporan" autocomplete="off" enctype="multipart/form-data" class="mt-3">
                @csrf

                @if($isEdit ?? false)
                    @if($lembur->laporan_rejected_reason)
                        <div class="bg-rose-50 border border-rose-200 rounded-xl p-3 mb-3 flex gap-2.5">
                            <i data-lucide="alert-circle" class="text-rose-600 shrink-0 mt-0.5" style="width:18px;height:18px;"></i>
                            <div>
                                <p class="text-[12px] font-semibold text-rose-700">Laporan Ditolak</p>
                                <p class="text-[11px] text-rose-600">{{ $lembur->laporan_rejected_reason }}</p>
                            </div>
                        </div>
                    @endif
                @endif

                {{-- Deskripsi Pekerjaan --}}
                <div class="form-group">
                    <label class="text-sm font-medium text-[#1c1917]">Deskripsi Pekerjaan <span class="text-red-500">*</span></label>
                    <textarea name="deskripsi_pekerjaan" id="deskripsi_pekerjaan" rows="5" maxlength="3000"
                              class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors"
                              placeholder="Jelaskan pekerjaan yang dilakukan saat lembur..." required minlength="10">{{ old('deskripsi_pekerjaan') }}</textarea>
                    <small class="text-[#a8a29e] text-[11px]">Min. 10 karakter, maks. 3000 karakter.</small>
                </div>

                {{-- Upload Gambar --}}
                <div class="form-group mt-2">
                    <label class="text-sm font-medium text-[#1c1917]">Foto Hasil Kerja <span class="text-red-500">*</span></label>
                    <small class="text-red-500 block -mt-1 mb-2">* Minimal 2 foto, maksimal 5 foto. Format: JPG, JPEG, PNG (Maks. 4 MB per foto)</small>
                    <input type="file" name="laporan_images[]" id="laporan_images" multiple accept="image/jpg,image/jpeg,image/png"
                           class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors">
                </div>

                {{-- Preview Gambar --}}
                <div id="image-preview" class="grid grid-cols-3 gap-2 mt-2"></div>

                {{-- Submit --}}
                <div class="form-group mt-3">
                    <button class="btn btn-primary w-full">{{ $isEdit ?? false ? 'Update Laporan' : 'Kirim Laporan' }}</button>
                </div>
            </form>
        </div>
    </div>

@endsection

@push('myscript')
<script>
    document.addEventListener('DOMContentLoaded', function () {

        // ── Auto-numbering deskripsi pekerjaan ──
        var el = document.getElementById('deskripsi_pekerjaan');
        var MAX = 10;

        function maxLineNumber(text) {
            var max = 0;
            text.split("\n").forEach(function(l) {
                var m = l.match(/^(\d+)\.\s/);
                if (m) max = Math.max(max, parseInt(m[1]));
            });
            return max;
        }

        function renumber(text) {
            var lines = text.split("\n");
            var out = [], num = 1;
            for (var i = 0; i < lines.length; i++) {
                var content = lines[i].replace(/^\d+[\.\s]*/, "");
                if (content === "" && i === lines.length - 1) {
                    out.push("");
                } else if (content === "") {
                    continue;
                } else {
                    out.push(num + ". " + content);
                    num++;
                }
            }
            return out.join("\n");
        }

        el.addEventListener("focus", function() {
            if (this.value === "") {
                this.value = "1. ";
            }
        });

        el.addEventListener("keydown", function(e) {
            var val = this.value;
            var pos = this.selectionStart;

            // ENTER
            if (e.keyCode === 13) {
                e.preventDefault();
                var lines = val.split("\n");
                var trailing = lines[lines.length - 1] === "";
                var totalLines = trailing ? lines.length - 1 : lines.length;
                if (totalLines >= MAX) return;

                var nextNum = maxLineNumber(val) + 1;
                var cleanVal = trailing ? val.substring(0, val.length - 1) : val;
                var cleanPos = Math.min(pos, cleanVal.length);
                var before = cleanVal.substring(0, cleanPos);
                var after = cleanVal.substring(cleanPos);

                this.value = before + "\n" + nextNum + ". " + after;
                var newPos = before.length + 1 + String(nextNum).length + 2;
                this.setSelectionRange(newPos, newPos);
                return;
            }

            // BACKSPACE
            if (e.keyCode === 8 && pos > 0) {
                var beforeCursor = val.substring(0, pos);
                var lines = val.split("\n");
                var lineIdx = beforeCursor.split("\n").length - 1;
                var currentLine = lines[lineIdx];

                if (/^\d+\.?\s?$/.test(currentLine)) {
                    e.preventDefault();
                    if (lines.length <= 1) {
                        this.value = "";
                        this.setSelectionRange(0, 0);
                        return;
                    }
                    lines.splice(lineIdx, 1);
                    var newVal = renumber(lines.join("\n"));
                    this.value = newVal;
                    var targetIdx = Math.max(0, lineIdx - 1);
                    var newLines = newVal.split("\n");
                    var cursorPos = 0;
                    for (var i = 0; i < targetIdx; i++) cursorPos += newLines[i].length + 1;
                    cursorPos += newLines[targetIdx].length;
                    this.setSelectionRange(cursorPos, cursorPos);
                    return;
                }

                var lineStart = beforeCursor.lastIndexOf("\n") + 1;
                var linePrefix = currentLine.match(/^(\d+)\.\s/);
                if (linePrefix && pos === lineStart + linePrefix[0].length) {
                    e.preventDefault();
                    var prevLineIdx = lineIdx - 1;
                    if (prevLineIdx < 0) return;
                    var prevLine = lines[prevLineIdx];
                    var content = currentLine.replace(/^\d+\.\s/, "");
                    lines[prevLineIdx] = prevLine + content;
                    lines.splice(lineIdx, 1);
                    var newVal = renumber(lines.join("\n"));
                    this.value = newVal;
                    var newLines = newVal.split("\n");
                    var cursorPos = 0;
                    for (var i = 0; i < prevLineIdx; i++) cursorPos += newLines[i].length + 1;
                    cursorPos += prevLine.length;
                    this.setSelectionRange(cursorPos, cursorPos);
                    return;
                }
            }
        });

        // ── Image preview ──
        const input = document.getElementById('laporan_images');
        const preview = document.getElementById('image-preview');
        let files = [];

        input.addEventListener('change', function() {
            const newFiles = Array.from(this.files);
            files = [...files, ...newFiles].slice(0, 5);
            renderPreview();
            updateInput();
        });

        function renderPreview() {
            preview.innerHTML = '';
            files.forEach((file, idx) => {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const div = document.createElement('div');
                    div.className = 'relative';
                    div.innerHTML = `
                        <img src="${e.target.result}" class="w-full h-20 object-cover rounded-lg border border-[#f0ece8]" alt="Preview">
                        <button type="button" data-idx="${idx}" class="remove-img absolute top-1 right-1 w-5 h-5 bg-red-500 text-white rounded-full text-[10px] flex items-center justify-center">✕</button>
                    `;
                    preview.appendChild(div);
                };
                reader.readAsDataURL(file);
            });

            document.querySelectorAll('.remove-img').forEach(btn => {
                btn.addEventListener('click', function() {
                    files.splice(parseInt(this.dataset.idx), 1);
                    renderPreview();
                    updateInput();
                });
            });
        }

        function updateInput() {
            const dt = new DataTransfer();
            files.forEach(f => dt.items.add(f));
            input.files = dt.files;
        }

        document.getElementById('form_laporan').addEventListener('submit', function(e) {
            e.preventDefault();

            // Guard anti double-submit: dialog konfirmasi bisa dibuka berkali-kali
            // sebelum submit pertama selesai, yang berujung "Laporan sudah pernah dikirim".
            if (window.__laporanSubmitting) return false;
            window.__laporanSubmitting = true;

            var fail = function (text) {
                window.__laporanSubmitting = false;
                Swal.fire({ title: 'Error!', icon: 'warning', text: text, confirmButtonColor: '#7a5234' });
                return false;
            };

            var deskripsi = document.getElementById('deskripsi_pekerjaan').value.trim();
            if (deskripsi.length < 10) {
                return fail('Deskripsi pekerjaan minimal 10 karakter!');
            }

            if (files.length < 2) {
                return fail('Foto hasil kerja minimal 2 foto!');
            }

            if (input.files.length !== files.length) {
                return fail('Foto tidak terbaca oleh browser. Coba pilih ulang foto-nya.');
            }

            // Validasi format & ukuran SEBELUM submit: server menolak file yang tidak
            // valid (JPG/JPEG/PNG/WebP, maks 4MB per file) — kalau lolos client tapi
            // ditolak server, dulu error-nya tidak tampil sama sekali.
            var allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
            var totalBytes = 0;
            for (let f of files) {
                if (f.size > 4 * 1024 * 1024) {
                    return fail('Ukuran foto "' + f.name + '" melebihi 4MB!');
                }
                if (f.type && allowedTypes.indexOf(f.type) === -1) {
                    return fail('Format foto "' + f.name + '" tidak didukung (' + (f.type || 'tidak diketahui') + '). Gunakan JPG, JPEG, PNG, atau WebP.');
                }
                totalBytes += f.size;
            }

            var maxTotal = {{ $maxPostBytes }};
            if (totalBytes > maxTotal) {
                return fail('Total ukuran foto ' + (totalBytes / 1048576).toFixed(1) + ' MB melebihi batas upload server (' + (maxTotal / 1048576).toFixed(0) + ' MB). Kurangi jumlah atau ukuran foto.');
            }

            Swal.fire({
                title: 'Kirim Laporan Lembur?',
                text: 'Pastikan data yang dikirim sudah benar!',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#7a5234',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Ya, Kirim!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    var btn = document.querySelector('#form_laporan .btn-primary');
                    if (btn) { btn.disabled = true; btn.textContent = 'Mengirim...'; }
                    document.getElementById('form_laporan').submit();
                } else {
                    window.__laporanSubmitting = false;
                }
            });
        });
    });
</script>
@endpush

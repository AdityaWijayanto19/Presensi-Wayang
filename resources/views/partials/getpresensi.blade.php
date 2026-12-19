@if ($presensi->count() > 0)

    @foreach ($presensi as $p)

        @php
            // Foto placeholder '-' (input manual) dianggap tidak ada foto.
            $adaFotoIn = !empty($p->foto_in) && $p->foto_in !== '-';
            $foto_in = $adaFotoIn ? Storage::url('uploads/absensi/' . $p->foto_in) : null;
            $adaFotoOut = !empty($p->foto_out) && $p->foto_out !== '-';
            $foto_out = $adaFotoOut ? Storage::url('uploads/absensi/' . $p->foto_out) : null;
        @endphp

        <tr class="hover:bg-slate-50">

            <td class="px-2 py-1.5 text-xs">{{ $loop->iteration }}</td>

            <td class="px-2 py-1.5 text-xs">{{ $p->nik }}</td>

            <td class="px-2 py-1.5 text-xs truncate-cell">{{ $p->karyawan->nama_lengkap ?? '-' }}
                @if ($p->input_manual)
                    <span class="ml-1 inline-flex items-center rounded-full bg-indigo-100 text-indigo-700 text-[9px] px-1.5 py-0.5 font-medium"
                        title="Data absensi diinput manual oleh HR">Input Manual</span>
                @endif
            </td>

            <td class="px-2 py-1.5 text-xs truncate-cell">{{ $p->karyawan->unit ?? '-' }}</td>

            <td class="px-2 py-1.5 text-xs">{{ $p->jam_in }}</td>

            <td class="px-2 py-1.5 text-xs">
                @if ($adaFotoIn)
                    <img src="{{ url($foto_in) }}"
                        class="w-10 h-10 rounded-lg object-cover cursor-pointer foto-monitoring">
                @else
                    <span class="w-10 h-10 rounded-lg bg-slate-100 border border-slate-200 inline-flex items-center justify-center text-slate-400"
                        title="Foto tidak tersedia">
                        <i data-lucide="user" fill="currentColor" style="width:18px;height:18px;"></i>
                    </span>
                @endif
            </td>

            <td class="px-2 py-1.5 text-xs">
                @if ($p->jam_out != null)
                    {{ $p->jam_out }}
                @else
                    <span class="inline-flex items-center rounded-full bg-amber-100 text-amber-700 text-[10px] px-2 py-0.5 font-medium">Belum Presensi</span>
                @endif
            </td>

            <td class="px-2 py-1.5 text-xs">
                @if ($adaFotoOut)
                    <img src="{{ url($foto_out) }}"
                        class="w-10 h-10 rounded-lg object-cover cursor-pointer foto-monitoring">
                @else
                    <span class="w-10 h-10 rounded-lg bg-slate-100 border border-slate-200 inline-flex items-center justify-center text-slate-400"
                        title="Foto tidak tersedia">
                        <i data-lucide="user" fill="currentColor" style="width:18px;height:18px;"></i>
                    </span>
                @endif
            </td>

            <td class="px-2 py-1.5 text-xs">
                @if ($p->terlambat > 0)
                    <span class="inline-flex items-center rounded-full bg-red-100 text-red-700 text-[10px] px-2 py-0.5 font-medium">
                        Terlambat {{ $p->terlambat }}m
                    </span>
                @else
                    <span class="inline-flex items-center rounded-full bg-green-100 text-green-700 text-[10px] px-2 py-0.5 font-medium">
                        Tepat Waktu
                    </span>
                @endif
            </td>

            <td class="px-2 py-1.5 text-xs" style="min-width: 100px;">
                <div class="flex flex-col gap-1">
                    @if ($p->dicurigaiManipulasi())
                        <span class="inline-flex items-center justify-center rounded-full bg-red-100 text-red-700 text-[10px] px-2 py-0.5 font-medium"
                            title="Indikasi manipulasi lokasi: {{ implode(', ', $p->flags()) }}">
                            Anomali: {{ collect($p->flags())->map(fn ($f) => \App\Models\Presensi::FLAG_LABELS[$f] ?? $f)->implode(', ') }}
                        </span>
                    @endif

                    @if ($p->lokasi_in_jarak !== null || $p->lokasi_out_jarak !== null)
                        <span class="inline-flex items-center justify-center rounded-full bg-slate-100 text-slate-600 text-[10px] px-2 py-0.5 font-medium">
                            @if ($p->lokasi_in_jarak !== null)
                                Masuk {{ $p->lokasi_in_jarak }} m
                            @endif
                            @if ($p->lokasi_in_jarak !== null && $p->lokasi_out_jarak !== null)
                                &middot;
                            @endif
                            @if ($p->lokasi_out_jarak !== null)
                                Pulang {{ $p->lokasi_out_jarak }} m
                            @endif
                        </span>
                    @endif

                    <button type="button"
                        class="inline-flex items-center justify-center rounded bg-blue-600 px-2 py-0.5 text-[10px] font-medium text-white hover:bg-blue-700 transition-colors tampilkanpetamasuk"
                        data-id="{{ $p->id }}">
                        Masuk
                    </button>

                    @if ($p->lokasi_out != null)
                        <button type="button"
                            class="inline-flex items-center justify-center rounded bg-blue-600 px-2 py-0.5 text-[10px] font-medium text-white hover:bg-blue-700 transition-colors tampilkanpetapulang"
                            data-id="{{ $p->id }}">
                            Pulang
                        </button>
                    @endif

                    @can('presensi-edit', null, 'user')
                        <button type="button"
                            class="inline-flex items-center justify-center rounded bg-slate-600 px-2 py-0.5 text-[10px] font-medium text-white hover:bg-slate-700 transition-colors edit-presensi"
                            data-id="{{ $p->id }}"
                            data-jam_in="{{ $p->jam_in }}"
                            data-jam_out="{{ $p->jam_out }}"
                            data-unit="{{ $p->karyawan->unit ?? '' }}"
                            data-jam_masuk="{{ $jamMasukMap[$p->karyawan->unit ?? ''] ?? '08:00:00' }}">
                            Edit
                        </button>
                    @endcan

                    @can('presensi-delete', null, 'user')
                        <form action="/presensi/{{ $p->id }}/delete" method="POST" class="m-0">
                            @csrf
                            <button type="submit"
                                class="w-full inline-flex items-center justify-center rounded bg-rose-600 px-2 py-0.5 text-[10px] font-medium text-white hover:bg-rose-700 transition-colors delete-confirm">
                                Hapus
                            </button>
                        </form>
                    @endcan
                </div>
            </td>

        </td>
    </tr>

    @endforeach

@else

    <tr>
        <td colspan="10"
            class="px-2 py-6 text-center text-xs text-slate-500">
            Data presensi tidak ditemukan
        </td>
    </tr>

@endif

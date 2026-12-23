@props(['karyawan' => null, 'unitperusahaan'])

<form action="{{ $karyawan ? '/karyawan/' . $karyawan->nik . '/update' : '/karyawan/store' }}" method="POST" id="formKaryawan"
    enctype="multipart/form-data">

    @csrf

    @if ($karyawan)
        <input type="hidden" name="page" value="{{ request()->get('page', 1) }}">
    @endif

    {{-- NIK --}}
    <x-admin.input name="nik" id="nik" value="{{ old('nik', $karyawan?->nik) }}" placeholder="NIK" autocomplete="off"
        icon="file-text" :error="$errors->first('nik')" />

    {{-- Nama Lengkap --}}
    <x-admin.input name="nama_lengkap" id="nama_lengkap" value="{{ old('nama_lengkap', $karyawan?->nama_lengkap) }}"
        placeholder="Nama Lengkap" autocomplete="off"
        icon="user" :error="$errors->first('nama_lengkap')" />

    {{-- Posisi --}}
    <x-admin.input name="posisi" id="posisi" value="{{ old('posisi', $karyawan?->posisi) }}"
        placeholder="Posisi (contoh: Staff Accounting)" autocomplete="off"
        icon="briefcase" :error="$errors->first('posisi')" />

    {{-- Jabatan --}}
    <x-admin.select name="jabatan" id="jabatan" label="Jabatan <span class='text-red-500'>*</span>"
        placeholder="Pilih Jabatan" required>
        <option value="Intern" {{ ($karyawan?->jabatan ?? '') == 'Intern' ? 'selected' : '' }}>Intern</option>
        <option value="Staff" {{ ($karyawan?->jabatan ?? '') == 'Staff' ? 'selected' : '' }}>Staff</option>
        <option value="SPV" {{ ($karyawan?->jabatan ?? '') == 'SPV' ? 'selected' : '' }}>Supervisor</option>
        <option value="Manager" {{ ($karyawan?->jabatan ?? '') == 'Manager' ? 'selected' : '' }}>Manager</option>
        <option value="GM" {{ ($karyawan?->jabatan ?? '') == 'GM' ? 'selected' : '' }}>General Manager</option>
        <option value="Direktur" {{ ($karyawan?->jabatan ?? '') == 'Direktur' ? 'selected' : '' }}>Direktur</option>
    </x-admin.select>

    {{-- Role Approved --}}
    @php
        $showRoleApproved = $karyawan && !empty($karyawan->jabatan);
    @endphp
    <div id="role-approved-wrapper" style="{{ $showRoleApproved ? '' : 'display:none;' }}">
        <x-admin.select name="role_approved" id="role_approved" label="Role Approved" placeholder="Pilih Role Approved">
            <option value="Staff" {{ ($karyawan?->role_approved ?? '') == 'Staff' ? 'selected' : '' }}>Staff</option>
            <option value="SPV" {{ ($karyawan?->role_approved ?? '') == 'SPV' ? 'selected' : '' }}>SPV
                (Supervisor)</option>
            <option value="Manager" {{ ($karyawan?->role_approved ?? '') == 'Manager' ? 'selected' : '' }}>Manager
            </option>
            <option value="GM" {{ ($karyawan?->role_approved ?? '') == 'GM' ? 'selected' : '' }}>GM (General
                Manager)</option>
            <option value="Direktur" {{ ($karyawan?->role_approved ?? '') == 'Direktur' ? 'selected' : '' }}>Direktur
            </option>
        </x-admin.select>
        <small class="text-slate-500">Level role karyawan; atasan diambil satu tingkat di atas (Staff → SPV → Manager → GM → Direktur).</small>
    </div>

    {{-- Atasan --}}
    @php
        $showAtasan = $karyawan && !empty($karyawan->role_approved) && $karyawan->role_approved !== 'Direktur';
        $atasanList = collect();
        if ($showAtasan) {
            $atasanMap = ['Staff' => 'SPV', 'SPV' => 'Manager', 'Manager' => 'GM', 'GM' => 'Direktur', 'Direktur' => null];
            $targetPosisi = $atasanMap[$karyawan->role_approved] ?? null;
            if ($targetPosisi) {
                $atasanList = DB::table('karyawans')
                    ->where('role_approved', $targetPosisi)
                    ->where('nik', '!=', $karyawan->nik)
                    ->get();
            }
        }
    @endphp
    <div id="atasan-wrapper" style="{{ $showAtasan ? '' : 'display:none;' }}">
        <x-admin.select name="atasan_nik" id="atasan_nik" placeholder="Pilih Atasan">
            @foreach ($atasanList as $a)
                <option value="{{ $a->nik }}" {{ ($karyawan?->atasan_nik ?? '') == $a->nik ? 'selected' : '' }}>
                    {{ $a->nama_lengkap }} ({{ $a->jabatan }} - {{ $a->posisi }})</option>
            @endforeach
        </x-admin.select>
        <small class="text-slate-500">Atasan muncul sesuai Role Approved yang dipilih.</small>
    </div>

    {{-- Unit --}}
    <x-admin.select name="unit" id="unit" searchable placeholder="Pilih Unit">
        @foreach ($unitperusahaan as $u)
            <option value="{{ $u->unit }}" {{ ($karyawan?->unit ?? '') == $u->unit ? 'selected' : '' }}>
                {{ $u->perusahaan }}</option>
        @endforeach
    </x-admin.select>

    {{-- No. HP --}}
    <x-admin.input name="no_hp" id="no_hp" value="{{ old('no_hp', $karyawan?->no_hp) }}" placeholder="No. HP"
        autocomplete="off"
        icon="phone" :error="$errors->first('no_hp')" />

    {{-- Jatah Cuti --}}
    <x-admin.input type="number" name="jatah_cuti" id="jatah_cuti"
        value="{{ old('jatah_cuti', $karyawan?->jatah_cuti ?? 12) }}" placeholder="Jatah Cuti"
        min="0" max="12" required
        icon="calendar" :error="$errors->first('jatah_cuti')" />
    <small class="text-slate-500 -mt-1 block mb-2">Jatah cuti tahunan (maksimal 12 hari). Otomatis <b>12</b> saat
        status cuti Aktif (masa kerja ≥ 1 tahun) dan <b>0</b> saat Belum Aktif — tetap bisa diubah manual.</small>

    {{-- Tanggal Masuk --}}
    <x-admin.input type="date" name="tanggal_masuk" id="tanggal_masuk"
        value="{{ old('tanggal_masuk', $karyawan?->tanggal_masuk?->format('Y-m-d')) }}"
        label="Tanggal Masuk" icon="calendar" :error="$errors->first('tanggal_masuk')" />

    {{-- Tanggal Keluar --}}
    <x-admin.input type="date" name="tanggal_keluar" id="tanggal_keluar"
        value="{{ old('tanggal_keluar', $karyawan?->tanggal_keluar?->format('Y-m-d')) }}"
        label="Tanggal Keluar" icon="log-out" :error="$errors->first('tanggal_keluar')" />
    <small class="text-slate-500 -mt-1 block mb-2">Opsional — diisi bila karyawan sudah tidak bekerja.</small>

    {{-- Tanggal Lahir --}}
    <x-admin.input type="date" name="tanggal_lahir" id="tanggal_lahir"
        value="{{ old('tanggal_lahir', $karyawan?->tanggal_lahir?->format('Y-m-d')) }}"
        label="Tanggal Lahir" icon="cake" :error="$errors->first('tanggal_lahir')" />

    {{-- Preview Masa Kerja & Status Cuti (otomatis) --}}
    <div class="mb-2 grid grid-cols-2 gap-2">
        <div class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2">
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Masa Kerja</div>
            <div id="preview_masa_kerja" class="text-sm font-semibold text-slate-700">-</div>
        </div>
        <div class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2">
            <div class="text-[10px] font-medium text-slate-400 uppercase tracking-wider">Status Cuti</div>
            <div id="preview_status_cuti" class="mt-0.5"><span
                    class="inline-flex items-center rounded-full bg-slate-100 text-slate-500 text-[10px] px-2 py-0.5 font-medium">-</span>
            </div>
        </div>
    </div>
    <small class="text-slate-500 -mt-1 block mb-2">Masa kerja dihitung otomatis dari tanggal masuk & tanggal
        keluar. Status cuti menjadi <b>Aktif</b> setelah masa kerja mencapai 1 tahun.</small>

    {{-- Upload Foto --}}
    <x-admin.image-crop name="foto" id="foto" currentImage="{{ $karyawan?->foto }}" />
    @error('foto')
        <p class="mt-1 mb-2 text-xs text-red-600">{{ $message }}</p>
    @enderror

    @if ($karyawan)
        <input type="hidden" name="foto_lama" value="{{ $karyawan->foto }}">
    @else
        <input type="hidden" name="foto_lama" value="">
    @endif

    {{-- Password --}}
    <div class="relative mb-2">
        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
            <i data-lucide="lock" style="width:18px;height:18px;"></i>
        </span>
        <input type="password" name="password" id="password"
            class="w-full rounded-md border border-slate-300 pl-9 pr-10 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:outline-none transition-colors"
            placeholder="{{ $karyawan ? 'Kosongkan jika tidak diubah' : 'Password' }}"
            @if (!$karyawan) required @endif>
        <button type="button" onclick="togglePassword('password', this)"
            class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 transition-colors"
            tabindex="-1">
            <span class="eye-open"><i data-lucide="eye" style="width:18px;height:18px;"></i></span>
            <span class="eye-closed" style="display:none;"><i data-lucide="eye-off" style="width:18px;height:18px;"></i></span>
        </button>
    </div>
    @error('password')
        <p class="mt-1 mb-2 text-xs text-red-600">{{ $message }}</p>
    @enderror

    {{-- Submit --}}
    <div class="mt-2">
        @if ($karyawan)
            <x-admin.button variant="primary" icon="save" type="submit" block>Perbarui Data</x-admin.button>
        @else
            <x-admin.button variant="primary" icon="plus" type="submit" block>Simpan Data</x-admin.button>
        @endif
    </div>

</form>

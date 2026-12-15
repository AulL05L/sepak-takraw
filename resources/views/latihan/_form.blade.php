{{-- Dipakai create dan edit. Tabel kehadiran adalah tabel ISIAN: tiap atlet satu
     blok yang menumpuk di layar sempit, tidak ada yang digeser ke samping. --}}
@php
    $aksi = $sesi->exists ? '/latihan/'.$sesi->id : '/latihan';
@endphp

@if ($errors->any())
    <div class="sp-pesan sp-pesan-galat mt-4">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<form method="POST" action="{{ $aksi }}" class="mt-6 grid gap-4" data-catat-waktu>
    @csrf
    @if ($sesi->exists)
        @method('PUT')
    @endif

    <section class="sp-kartu">
        <h2 class="sp-kepala-bagian">Sesi</h2>

        <div class="mt-3 grid gap-4 sm:grid-cols-3">
            <div>
                <label for="session_date" class="sp-label-isian">Tanggal</label>
                <input type="date" id="session_date" name="session_date" required
                       max="{{ $tanggalMaks }}" value="{{ old('session_date', $tanggal) }}">
            </div>
            <div>
                <label for="duration_minutes" class="sp-label-isian">Durasi (menit)</label>
                <input type="number" id="duration_minutes" name="duration_minutes" required
                       inputmode="numeric" min="1" max="480"
                       value="{{ old('duration_minutes', $sesi->duration_minutes) }}">
            </div>
            <div>
                <label for="label" class="sp-label-isian">Jenis sesi</label>
                @php $jenisKini = old('label', $sesi->label); @endphp
                <select id="label" name="label" required>
                    <option value="" disabled @selected(blank($jenisKini))>Pilih jenis</option>
                    @foreach (App\Models\TrainingSession::JENIS + ($jenisKini && ! isset(App\Models\TrainingSession::JENIS[$jenisKini]) ? [$jenisKini => ucfirst($jenisKini)] : []) as $k => $n)
                        <option value="{{ $k }}" @selected($jenisKini === $k)>{{ $n }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mt-4">
            <label for="notes" class="sp-label-isian">Catatan (opsional)</label>
            <textarea id="notes" name="notes" rows="2" maxlength="2000">{{ old('notes', $sesi->notes) }}</textarea>
        </div>
    </section>

    <section class="sp-kartu">
        <h2 class="sp-kepala-bagian">Kehadiran dan RPE ({{ $baris->count() }} atlet)</h2>

        {{--
            Penjelasan ini perlu dibaca sekali, tetapi layar ini dibuka tiap
            hari di pinggir lapangan. Dilipat supaya tidak berdiri di antara
            pelatih dan pekerjaannya setiap kali.
        --}}
        <details class="sp-penjelasan">
            <summary>Cara mengisi</summary>
            <p class="sp-bantuan">
                RPE 1 sampai 10, hanya disimpan untuk yang hadir. Kosongkan bila RPE belum dilaporkan atlet. Kehadiran dipilih sendiri untuk tiap atlet, tanpa nilai bawaan; yang berlabel Belum dicatat boleh dilewati saat mengubah sesi.
                <strong>RPE yang sudah diisi atlet tidak bisa dikosongkan dari sini:</strong> memilih &quot;Belum ada&quot; membiarkan nilai atlet apa adanya, tidak menghapusnya. Untuk mengoreksinya, pilih angka yang benar, atau minta atlet mengubahnya sendiri.
            </p>
        </details>

        {{--
            Sebagian besar atlet hadir, jadi tanpa pintasan pelatih menekan
            Hadir dua puluh empat kali sebelum sampai ke keadaan yang paling
            lazim. Tombol ini BUKAN nilai bawaan: nilai bawaan mengarang
            kehadiran tanpa ada yang memutuskan, sedangkan ini ditekan sendiri
            oleh pelatih dan hasilnya langsung terlihat di layar.

            Hanya mengisi yang BELUM dipilih. Pelatih yang sudah menandai dua
            atlet sakit lalu menekan tombol ini tidak kehilangan kedua pilihan
            itu — kalau tombolnya menimpa semua, ia justru menjadi perangkap.
        --}}
        <p class="sp-bantuan">
            <button type="button" class="sp-tombol" data-tandai-hadir="hadir">Tandai sisanya hadir</button>
            <span class="sp-redup">Hanya mengisi atlet yang belum dipilih; yang sudah ditandai tidak berubah.</span>
        </p>

        @foreach ($baris as $i => $isian)
            @php
                $kehadiran = old("participations.{$i}.attendance", $isian['attendance']);
                $rpe = old("participations.{$i}.rpe", $isian['rpe']);
                // Saat membuat, setiap atlet wajib diputuskan. Saat mengedit, atlet yang belum
                // punya baris boleh dibiarkan: kehadirannya tidak dikarang.
                $wajib = ! $sesi->exists || $isian['attendance'] !== null;
            @endphp
            <div class="sp-hadir-baris" role="group" aria-labelledby="kode{{ $i }}">
                <input type="hidden" name="participations[{{ $i }}][athlete_id]" value="{{ $isian['athlete']->id }}">
                <span class="sp-hadir-kode" id="kode{{ $i }}">
                    {{ $isian['athlete']->label }}
                    @unless ($wajib)
                        <span class="sp-lencana">Belum dicatat</span>
                    @endunless
                </span>

                <div class="sp-skala" role="radiogroup" aria-label="Kehadiran {{ $isian['athlete']->label }}">
                    @foreach (App\Enums\Attendance::cases() as $pilihan)
                        <div class="sp-skala-pil">
                            <input type="radio" id="h{{ $i }}-{{ $pilihan->value }}"
                                   name="participations[{{ $i }}][attendance]" value="{{ $pilihan->value }}"
                                   @required($wajib) @checked($kehadiran === $pilihan->value)>
                            <label for="h{{ $i }}-{{ $pilihan->value }}">{{ $pilihan->label() }}</label>
                        </div>
                    @endforeach
                </div>

                <div>
                    <label for="rpe{{ $i }}" class="sp-label-isian">RPE</label>
                    <select id="rpe{{ $i }}" name="participations[{{ $i }}][rpe]">
                        <option value="">Belum ada</option>
                        @foreach (range(1, 10) as $nilai)
                            <option value="{{ $nilai }}" @selected((string) $rpe === (string) $nilai)>{{ $nilai }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        @endforeach
    </section>

    <div class="flex flex-wrap items-center gap-3">
        <button type="submit" class="sp-tombol sp-tombol-utama sp-tombol-blok">Simpan sesi</button>
        <a href="{{ $sesi->exists ? '/latihan/'.$sesi->id : '/latihan' }}" class="sp-tombol sp-tombol-kedua sp-tombol-blok">Batal</a>
    </div>
</form>

{{-- Isian RPE milik atlet yang sedang masuk. Butuh: $sesi, $p (partisipasinya). --}}
<section class="sp-kartu mt-6" aria-labelledby="judul-rpe-saya">
    <div class="flex flex-wrap items-center gap-3">
        <h2 id="judul-rpe-saya" class="text-lg font-bold">Seberapa berat latihan ini?</h2>
        <span @class(['sp-lencana', 'sp-lencana-sukses' => $p->attendance->countsAsPresent()])>{{ $p->attendance->label() }}</span>
    </div>

    @if ($p->attendance->countsAsPresent())
        @can('updateRpe', [App\Models\TrainingSession::class, $p])
            <form method="POST" action="/latihan/{{ $sesi->id }}/partisipasi/{{ $p->id }}" class="mt-4">
                @csrf
                @method('PUT')
                <fieldset class="sp-skala sp-skala-sepuluh">
                    <legend class="sr-only">RPE saya, 1 sampai 10</legend>
                    @foreach (range(1, 10) as $nilai)
                        <div class="sp-skala-pil">
                            <input type="radio" id="rpe-{{ $nilai }}" name="rpe" value="{{ $nilai }}" required @checked((int) old('rpe', $p->rpe) === $nilai)>
                            <label for="rpe-{{ $nilai }}">{{ $nilai }}</label>
                        </div>
                    @endforeach
                </fieldset>
                <div class="sp-skala-ujung">
                    <span>1 = Sangat ringan</span>
                    <span>10 = Paling berat</span>
                </div>
                <button type="submit" class="sp-tombol sp-tombol-utama sp-tombol-blok mt-4">Simpan RPE</button>
            </form>
        @endcan

        @if ($p->load_au !== null)
            <p class="sp-redup mt-4">Tersimpan: RPE {{ $p->rpe }}, beban <strong>{{ number_format($p->load_au, 0, ',', '.') }} AU</strong></p>
        @endif
    @else
        <p class="sp-redup mt-4">RPE hanya diisi untuk sesi yang kamu hadiri.</p>
    @endif
</section>

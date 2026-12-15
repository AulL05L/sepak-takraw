{{--
    Keputusan pelatih atas arah pemulihan hari ini untuk satu atlet.
    Pelatih fisik melihat tiga tombol; yang lain hanya membaca keputusannya.
    Butuh: $atlet, $keputusan (RecoveryDecision|null).
--}}
<div class="sp-keputusan">
    @if ($keputusan)
        <p class="sp-keputusan-tercatat">
            <span class="sp-lencana" data-keputusan="{{ $keputusan->keputusan->value }}">{{ $keputusan->keputusan->label() }}</span>
            <small class="sp-redup">oleh {{ $keputusan->user?->name ?? 'pelatih' }}@if ($keputusan->catatan): {{ $keputusan->catatan }}@endif</small>
        </p>
    @endif
    @if (auth()->user()->role->managesAthletes())
        <form method="POST" action="{{ route('pemulihan.keputusan', $atlet) }}" class="sp-keputusan-form">
            @csrf
            <span class="sp-keputusan-tanya">{{ $keputusan ? 'Ubah keputusan' : 'Keputusan pelatih' }}</span>
            <input type="text" name="catatan" maxlength="200" placeholder="Catatan singkat, boleh kosong" aria-label="Catatan keputusan untuk {{ $atlet->label }}" value="{{ $keputusan?->catatan }}">
            <div class="sp-keputusan-tombol">
                @foreach (App\Enums\KeputusanPelatih::cases() as $k)
                    <button type="submit" name="keputusan" value="{{ $k->value }}" class="sp-tombol" @if ($keputusan?->keputusan === $k) aria-pressed="true" @endif>{{ $k->label() }}</button>
                @endforeach
            </div>
        </form>
    @endif
</div>

{{-- Satu frasa status taper. Butuh $t dari Taper::untuk(). --}}
@php
    $statusTaper = [
        'belum_turun' => ['▲', 'belum cukup turun'],
        'sesuai' => ['●', 'sesuai target'],
        'terlalu_turun' => ['▼', 'turun terlalu banyak'],
        'tanpa_acuan' => ['◇', 'belum ada beban acuan'],
    ][$t['status']];
@endphp
<span class="sp-taper-status" data-taper="{{ $t['status'] }}">
    {{ $statusTaper[0] }} Menuju lomba:
    @if ($t['turun'] === null)
        {{ $statusTaper[1] }}
    @else
        beban {{ $t['turun'] >= 0 ? 'turun' : 'naik' }} {{ abs(round($t['turun'] * 100)) }}%, {{ $statusTaper[1] }}
    @endif
</span>

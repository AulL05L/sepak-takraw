{{-- Butir tes: hasil tes fisik. Menerima $sesi, $ringkasan, dan $bisaUbah dari TestResultItem.
     Galat dibaca dari error bag hasil_tes; formulir isiannya ada di halaman per atlet. --}}
@php($bag = $errors->getBag('hasil_tes'))
<section class="sp-kartu sp-gulung mt-6">
    <div class="flex flex-wrap items-center gap-3">
        <h2 class="sp-kepala-bagian">Hasil tes fisik</h2>
        @if ($bisaUbah)
            <a href="/tes/{{ $sesi->id }}/isi-tabel" class="sp-tombol sp-tombol-utama ml-auto">Isi semua atlet (tabel)</a>
        @endif
    </div>
    @if ($bag->any())
        <div class="sp-pesan sp-pesan-galat mt-3">
            @foreach ($bag->all() as $galat)
                <p>{{ $galat }}</p>
            @endforeach
        </div>
    @endif
    <table class="sp-tabel">
        <thead>
            <tr>
                <th>Atlet</th>
                <th>Hasil tercatat</th>
                <th>Status</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($ringkasan as $r)
                <tr>
                    <td class="font-bold">{{ $r['atlet']->label }}</td>
                    @php($kurang = max(0, $r['diharapkan'] - $r['terisi']))
                    <td>{{ $r['terisi'] }} <span class="sp-redup">dari {{ $r['diharapkan'] }}</span></td>
                    <td class="sp-status-hasil">
                        {{-- Tiap atlet selalu punya status, bukan hanya yang bermasalah. --}}
                        @if ($r['terisi'] === 0)
                            <span class="sp-lencana">○ Belum dites</span>
                        @elseif ($kurang > 0)
                            <span class="sp-lencana sp-lencana-kuning">▲ Kurang {{ $kurang }} tes</span>
                        @elseif ($r['menunggu'] === 0)
                            <span class="sp-lencana sp-lencana-hijau">● Lengkap</span>
                        @endif
                        @if ($r['menunggu'] > 0)
                            <span class="sp-lencana sp-lencana-aksen" title="RAST butuh berat badan pada sesi ini; isi di pengukuran tubuh.">Menunggu berat badan ({{ $r['menunggu'] }})</span>
                        @endif
                    </td>
                    <td>
                        <a href="/tes/{{ $sesi->id }}/atlet/{{ $r['atlet']->id }}">{{ $bisaUbah ? 'Isi atau ubah' : 'Lihat' }}</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center text-redup">Belum ada atlet.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</section>

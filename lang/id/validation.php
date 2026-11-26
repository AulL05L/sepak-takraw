<?php

/*
 * Pesan validasi bawaan dalam bahasa Indonesia.
 *
 * Ditulis tangan, TANPA pustaka terjemahan: menambah paket composer hanya untuk
 * teks ini tidak sebanding dengan biayanya, dan kalimat di bawah ini harus bisa
 * dibaca penguji, bukan hasil terjemahan otomatis.
 *
 * Yang dipakai setiap hari TETAP pesan di masing-masing FormRequest: pesan di
 * sana menyebut nama kolom dalam kalimat ("Berat badan harus antara 30 dan 200
 * kg"), jadi lebih jelas daripada kalimat umum di berkas ini. Berkas ini adalah
 * jaring: aturan yang belum diberi pesan sendiri tidak lagi muncul berbahasa
 * Inggris di tengah layar yang seluruhnya berbahasa Indonesia.
 *
 * config('app.fallback_locale') sengaja dibiarkan 'en'. Kunci yang belum ada di
 * sini jatuh ke kalimat bawaan framework (bahasa Inggris, tetapi kalimat utuh),
 * bukan ke teks mentah seperti "validation.required".
 */

return [
    'accepted' => ':attribute harus disetujui.',
    'active_url' => ':attribute bukan URL yang sah.',
    'after' => ':attribute harus tanggal setelah :date.',
    'after_or_equal' => ':attribute harus tanggal :date atau setelahnya.',
    'alpha' => ':attribute hanya boleh berisi huruf.',
    'alpha_dash' => ':attribute hanya boleh berisi huruf, angka, tanda hubung, dan garis bawah.',
    'alpha_num' => ':attribute hanya boleh berisi huruf dan angka.',
    'array' => ':attribute harus berupa daftar.',
    'before' => ':attribute harus tanggal sebelum :date.',
    'before_or_equal' => ':attribute harus tanggal :date atau sebelumnya.',
    'between' => [
        'array' => ':attribute harus berisi antara :min dan :max item.',
        'file' => ':attribute harus antara :min dan :max kilobita.',
        'numeric' => ':attribute harus antara :min dan :max.',
        'string' => ':attribute harus antara :min dan :max karakter.',
    ],
    'boolean' => ':attribute harus benar atau salah.',
    'confirmed' => 'Konfirmasi :attribute tidak sama.',
    'current_password' => 'Sandi yang dimasukkan salah.',
    'date' => ':attribute bukan tanggal yang sah.',
    'date_equals' => ':attribute harus tanggal :date.',
    'date_format' => 'Format :attribute tidak sesuai :format.',
    'decimal' => ':attribute harus punya :decimal angka desimal.',
    'different' => ':attribute dan :other harus berbeda.',
    'digits' => ':attribute harus terdiri dari :digits angka.',
    'digits_between' => ':attribute harus terdiri dari :min sampai :max angka.',
    'distinct' => ':attribute bernilai ganda.',
    'email' => ':attribute harus berupa alamat surel yang sah.',
    'ends_with' => ':attribute harus diakhiri salah satu dari: :values.',
    'enum' => ':attribute yang dipilih tidak sah.',
    'exists' => ':attribute yang dipilih tidak ditemukan.',
    'filled' => ':attribute wajib diisi.',
    'gt' => [
        'array' => ':attribute harus berisi lebih dari :value item.',
        'numeric' => ':attribute harus lebih besar dari :value.',
        'string' => ':attribute harus lebih dari :value karakter.',
    ],
    'gte' => [
        'array' => ':attribute harus berisi :value item atau lebih.',
        'numeric' => ':attribute harus :value atau lebih.',
        'string' => ':attribute harus :value karakter atau lebih.',
    ],
    'in' => ':attribute yang dipilih tidak sah.',
    'in_array' => ':attribute harus ada di dalam :other.',
    'integer' => ':attribute harus berupa bilangan bulat.',
    'json' => ':attribute harus berupa teks JSON yang sah.',
    'lowercase' => ':attribute harus berupa huruf kecil.',
    'lt' => [
        'array' => ':attribute harus berisi kurang dari :value item.',
        'numeric' => ':attribute harus lebih kecil dari :value.',
        'string' => ':attribute harus kurang dari :value karakter.',
    ],
    'lte' => [
        'array' => ':attribute tidak boleh berisi lebih dari :value item.',
        'numeric' => ':attribute harus :value atau kurang.',
        'string' => ':attribute harus :value karakter atau kurang.',
    ],
    'max' => [
        'array' => ':attribute paling banyak :max item.',
        'file' => ':attribute paling besar :max kilobita.',
        'numeric' => ':attribute paling besar :max.',
        'string' => ':attribute paling banyak :max karakter.',
    ],
    'min' => [
        'array' => ':attribute paling sedikit :min item.',
        'file' => ':attribute paling kecil :min kilobita.',
        'numeric' => ':attribute paling kecil :min.',
        'string' => ':attribute paling sedikit :min karakter.',
    ],
    'not_in' => ':attribute yang dipilih tidak sah.',
    'numeric' => ':attribute harus berupa angka.',
    'password' => [
        'letters' => ':attribute harus memuat sedikitnya satu huruf.',
        'mixed' => ':attribute harus memuat huruf besar dan huruf kecil.',
        'numbers' => ':attribute harus memuat sedikitnya satu angka.',
        'symbols' => ':attribute harus memuat sedikitnya satu lambang.',
        'uncompromised' => ':attribute pernah muncul di kebocoran data. Pilih yang lain.',
    ],
    'present' => ':attribute harus ada.',
    'prohibited' => ':attribute tidak boleh diisi.',
    'prohibited_if' => ':attribute tidak boleh diisi bila :other bernilai :value.',
    'prohibits' => ':attribute membuat :other tidak boleh diisi.',
    'regex' => 'Format :attribute tidak sah.',
    'required' => ':attribute wajib diisi.',
    'required_if' => ':attribute wajib diisi bila :other bernilai :value.',
    'required_unless' => ':attribute wajib diisi kecuali :other bernilai :values.',
    'required_with' => ':attribute wajib diisi bila ada :values.',
    'required_with_all' => ':attribute wajib diisi bila ada :values.',
    'required_without' => ':attribute wajib diisi bila tidak ada :values.',
    'required_without_all' => ':attribute wajib diisi bila tidak ada satu pun dari :values.',
    'same' => ':attribute dan :other harus sama.',
    'size' => [
        'array' => ':attribute harus berisi :size item.',
        'file' => ':attribute harus berukuran :size kilobita.',
        'numeric' => ':attribute harus bernilai :size.',
        'string' => ':attribute harus :size karakter.',
    ],
    'starts_with' => ':attribute harus dimulai salah satu dari: :values.',
    'string' => ':attribute harus berupa teks.',
    'unique' => ':attribute sudah dipakai.',
    'uppercase' => ':attribute harus berupa huruf besar.',
    'url' => ':attribute bukan URL yang sah.',
    'uuid' => ':attribute bukan UUID yang sah.',

    /*
     * Nama kolom yang muncul di tempat :attribute. Hanya kolom yang mungkin
     * terjaring pesan umum di atas; selebihnya sudah punya pesan sendiri.
     */
    'attributes' => [
        'athlete_id' => 'Atlet',
        'attendance' => 'Kehadiran',
        'birth_date' => 'Tanggal lahir',
        'code' => 'Kode atlet',
        'duration_minutes' => 'Durasi',
        'email' => 'Surel',
        'gender' => 'Jenis kelamin',
        'height_cm' => 'Tinggi badan',
        'is_active' => 'Status aktif',
        'label' => 'Jenis sesi',
        'name' => 'Nama',
        'notes' => 'Catatan',
        'password' => 'Sandi',
        'position' => 'Posisi',
        'rpe' => 'RPE',
        'session_date' => 'Tanggal sesi',
        'test_date' => 'Tanggal tes',
        'title' => 'Judul',
        'weight_kg' => 'Berat badan',
    ],

    'custom' => [],
];

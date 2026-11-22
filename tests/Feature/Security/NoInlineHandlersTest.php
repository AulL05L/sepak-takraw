<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class NoInlineHandlersTest extends TestCase
{
    /**
     * CSP aplikasi memakai script-src 'self', jadi seluruh handler inline
     * diblokir browser. Yang berbahaya bukan errornya, melainkan diamnya:
     * onsubmit="return confirm(...)" tidak pernah menampilkan dialog, dan
     * form aksi yang tidak bisa dibatalkan langsung terkirim.
     *
     * Konfirmasi ditulis lewat atribut data-confirm, ditangani resources/js/app.js.
     */
    public function test_tidak_ada_handler_inline_di_blade(): void
    {
        $pelanggar = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (preg_match('/\bon(submit|click|change|input|load|error)\s*=/i', $file->getContents())) {
                $pelanggar[] = $file->getRelativePathname();
            }
        }

        $this->assertSame(
            [],
            $pelanggar,
            'Handler inline diblokir CSP. Pakai data-confirm atau listener di resources/js/app.js.'
        );
    }

    public function test_aksi_tak_bisa_dibatalkan_memakai_data_confirm(): void
    {
        $show = File::get(resource_path('views/kuesioner/show.blade.php'));

        $this->assertStringContainsString('data-confirm="Setelah dikunci', $show);
        $this->assertStringContainsString('data-confirm="Hapus draft', $show);
    }

    public function test_listener_konfirmasi_ada_di_bundel_js(): void
    {
        $this->assertStringContainsString('data-confirm', File::get(resource_path('js/app.js')));
        $this->assertStringContainsString('dataset.confirm', File::get(resource_path('js/app.js')));
    }
}

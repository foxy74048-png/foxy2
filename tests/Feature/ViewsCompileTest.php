<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Toda tela precisa virar PHP válido: um "@if" colado numa palavra (texto@if) não compila e derruba a página. */
class ViewsCompileTest extends TestCase
{
    public function test_todas_as_telas_compilam(): void
    {
        $broken = [];
        foreach (File::allFiles(resource_path('views')) as $file) {
            try {
                token_get_all(app('blade.compiler')->compileString($file->getContents()), TOKEN_PARSE);
            } catch (\ParseError $e) {
                $broken[] = $file->getRelativePathname().': '.$e->getMessage();
            }
        }
        $this->assertSame([], $broken);
    }
}

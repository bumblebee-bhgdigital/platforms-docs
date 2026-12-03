<?php

namespace Tests\Feature;

require_once __DIR__ . '/DocsTestHarness.php';

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** Alle Blade-Views des Moduls müssen zu gültigem PHP kompilieren (Syntax-Gate für die Oberfläche). */
class DocsViewsTest extends TestCase
{
    use DocsTestHarness;

    public function test_all_views_compile_to_valid_php(): void
    {
        $this->bootDocs();
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->module . '/resources/views'));
        $n = 0;
        foreach ($files as $f) {
            if (! $f->isFile() || ! str_ends_with($f->getFilename(), '.blade.php')) {
                continue;
            }
            $php = Blade::compileString(file_get_contents($f->getPathname()));
            $tmp = tempnam(sys_get_temp_dir(), 'bl') . '.php';
            file_put_contents($tmp, $php);
            exec('php -l ' . escapeshellarg($tmp) . ' 2>&1', $out, $code);
            @unlink($tmp);
            $this->assertSame(0, $code, $f->getFilename() . ': ' . implode("\n", $out));
            $n++;
        }
        $this->assertGreaterThan(0, $n);
    }
}

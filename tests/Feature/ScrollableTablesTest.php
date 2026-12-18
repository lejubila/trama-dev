<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

it('wraps every table of the app pages in a horizontally scrollable box', function (): void {
    $tables = 0;
    $clipped = [];

    foreach (File::allFiles(resource_path('views/livewire')) as $file) {
        $lines = explode("\n", $file->getContents());
        foreach ($lines as $i => $line) {
            if (! str_contains($line, '<table')) {
                continue;
            }
            $tables++;
            // On a phone a table is wider than the screen: its box must scroll, not cut it.
            if (! str_contains($lines[$i - 1] ?? '', 'overflow-x-auto')) {
                $clipped[] = $file->getRelativePathname().':'.($i + 1);
            }
        }
    }

    expect($tables)->toBeGreaterThan(0)->and($clipped)->toBe([]);
});

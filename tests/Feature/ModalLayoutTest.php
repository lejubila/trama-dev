<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

// A dialog centred with items-center and taller than the screen overflows past
// the top, where scrolling can't reach. Use items-start + overflow-y-auto on
// the overlay and my-auto on the dialog.
it('keeps the top of tall form dialogs reachable on small screens', function (): void {
    $overlays = 0;
    foreach (File::allFiles(resource_path('views/livewire')) as $file) {
        preg_match_all('/class="(fixed inset-0 [^"]*justify-center[^"]*bg-black\/40[^"]*)"/', $file->getContents(), $matches);
        foreach ($matches[1] as $classes) {
            $overlays++;
            expect($classes)->not->toContain('items-center', $file->getRelativePathname())
                ->toContain('items-start')
                ->toContain('overflow-y-auto');
        }
    }

    expect($overlays)->toBeGreaterThan(10);
});

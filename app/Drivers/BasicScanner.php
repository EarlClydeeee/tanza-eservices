<?php

namespace App\Drivers;

use App\Contracts\FileScanner;

/** Finds only the EICAR test file. Connect a real scanner, such as ClamAV, before launch. */
class BasicScanner implements FileScanner
{
    public function isClean(string $path): bool
    {
        return ! str_contains((string) file_get_contents($path), 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE');
    }
}

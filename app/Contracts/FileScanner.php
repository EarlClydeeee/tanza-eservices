<?php

namespace App\Contracts;

interface FileScanner
{
    public function isClean(string $path): bool;
}

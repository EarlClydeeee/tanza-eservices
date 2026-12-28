<?php

namespace App\Services;

use App\Contracts\FileScanner;
use App\Models\Document;
use App\Models\ServiceRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Stores uploaded files encrypted, under random names, on a private disk. */
class DocumentStore
{
    public function __construct(private FileScanner $scanner) {}

    /** Returns an error message, or null when the file is fine. Reads the content, not the file name. */
    public function problem(UploadedFile $file): ?string
    {
        if (! $file->isValid() || $file->getSize() > config('tanza.documents.max_kb') * 1024) {
            return 'Choose a file smaller than 10 MB.';
        }
        $path = $file->getRealPath();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (! in_array($mime, config('tanza.documents.mimes'), true) || (str_starts_with($mime, 'image/') && @getimagesize($path) === false)) {
            return 'Choose a JPG, PNG, WebP, or PDF file.';
        }

        return $this->scanner->isClean($path) ? null : 'This file did not pass the safety check. Choose another file.';
    }

    public function store(UploadedFile $file, ServiceRequest $request, string $type): Document
    {
        if ($problem = $this->problem($file)) {
            throw ValidationException::withMessages(['files' => $problem]);
        }
        $disk = config('tanza.documents.disk');
        $path = 'documents/'.now()->format('Y/m').'/'.Str::random(48);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        Storage::disk($disk)->put($path, Crypt::encryptString(file_get_contents($file->getRealPath())));

        $request->documents()->where('type', $type)->whereNull('replaced_at')->update(['replaced_at' => now()]);

        return Document::create([
            'user_id' => $request->user_id, 'request_id' => $request->id, 'type' => $type, 'disk' => $disk, 'path' => $path,
            'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', $file->getClientOriginalName()) ?: 'file', 150, ''),
            'mime' => $mime, 'size' => $file->getSize(),
        ]);
    }

    public function read(Document $document): string
    {
        return Crypt::decryptString(Storage::disk($document->disk)->get($document->path));
    }

    public function purge(Document $document): void
    {
        Storage::disk($document->disk)->delete($document->path);
        $document->update(['purged_at' => now()]);
    }
}

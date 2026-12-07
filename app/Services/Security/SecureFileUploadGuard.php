<?php

declare(strict_types=1);

namespace App\Services\Security;

use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Zero-trust binary file inspection & anti-tampering guard across all uploads:
 * client AI documentation, Admin Media Gallery, Admin CV PDF, and Seller Artifacts.
 *
 * Defends against:
 * - MIME & extension spoofing (verifies real binary magic bytes via finfo)
 * - Double extensions, null bytes, path traversal & hidden dotfiles
 * - Polyglot payloads (PHP / HTML / JS / SVG embedded inside images or docs)
 * - Image decompression bombs / pixel floods (pre-storage getimagesize bounds)
 * - PDF active content exploits (/JavaScript, /JS, /Launch, /OpenAction, /XFA)
 * - ZIP / DOCX Zip-Slip (../, absolute paths) and Zip-Bombs (entry count, total uncompressed bytes & ratio)
 * - DOCX XML External Entity (XXE) injection (rejects <!DOCTYPE / <!ENTITY)
 */
final readonly class SecureFileUploadGuard
{
    /** @var list<string> */
    private const array FORBIDDEN_EXTENSIONS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phps',
        'shtml', 'html', 'htm', 'xhtml', 'svg', 'svgz', 'xml',
        'js', 'mjs', 'cjs', 'jsx', 'ts', 'tsx', 'vbs', 'wsf',
        'exe', 'dll', 'bat', 'cmd', 'com', 'msi', 'scr', 'ps1', 'sh', 'bash', 'zsh',
        'py', 'rb', 'pl', 'cgi', 'jsp', 'jspx', 'asp', 'aspx', 'htaccess', 'htpasswd',
    ];

    /** @var array<string, string> */
    public const array IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** @var array<string, list<string>> */
    public const array ASSISTANT_DOC_MIMES = [
        'application/pdf' => ['pdf'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/zip' => ['docx'],
        'text/plain' => ['txt', 'md'],
        'text/markdown' => ['md', 'txt'],
        'text/x-markdown' => ['md', 'txt'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];

    /** @var array<string, list<string>> */
    public const array ARTIFACT_MIMES = [
        'application/zip' => ['zip'],
        'application/x-zip-compressed' => ['zip'],
        'application/gzip' => ['gz', 'tgz'],
        'application/x-gzip' => ['gz', 'tgz'],
        'application/x-tar' => ['tar'],
        'application/pdf' => ['pdf'],
    ];

    private const int MAX_IMAGE_WIDTH = 6000;

    private const int MAX_IMAGE_HEIGHT = 6000;

    private const int MAX_ZIP_ENTRIES = 1500;

    private const int MAX_ZIP_UNCOMPRESSED_BYTES = 157286400; // 150 MB for seller release bundles

    private const int MAX_DOCX_ENTRIES = 180;

    private const int MAX_DOCX_UNCOMPRESSED_BYTES = 15728640; // 15 MB for client DOCX briefs

    private const float MAX_ZIP_RATIO = 55.0;

    /**
     * Validate a client documentation upload for the AI Brain assistant.
     *
     * @return array{
     *     original_name: string,
     *     safe_storage_name: string,
     *     detected_mime: string,
     *     extension: string,
     *     size_bytes: int,
     *     sha256: string,
     *     width: int|null,
     *     height: int|null
     * }
     */
    public function inspectAssistantDocument(UploadedFile $file, string $field = 'file'): array
    {
        $realPath = $this->requireReadablePath($file, $field);
        $rawName = $this->sanitizeDisplayName($file->getClientOriginalName(), $field);
        $this->rejectDangerousFilename($rawName, $field);

        $sizeBytes = (int) ($file->getSize() ?: filesize($realPath));
        if ($sizeBytes <= 0 || $sizeBytes > 5 * 1024 * 1024) {
            $this->fail($field, 'Uploaded document must be between 1 byte and 5 MB.');
        }

        $clientExt = strtolower(pathinfo($rawName, PATHINFO_EXTENSION));
        $detectedMime = $this->detectMime($realPath);

        // Allow empty/tiny markdown or txt files where finfo reports inode/x-empty or text/plain
        if (! isset(self::ASSISTANT_DOC_MIMES[$detectedMime])) {
            $this->fail($field, 'Unsupported or tampered file format. Allowed: PDF, DOCX, TXT, MD, PNG, JPG, WEBP.');
        }

        $allowedExts = self::ASSISTANT_DOC_MIMES[$detectedMime];

        // Disambiguate application/zip -> strictly require .docx extension & genuine OOXML structure
        if ($detectedMime === 'application/zip' && $clientExt !== 'docx') {
            $this->fail($field, 'Raw ZIP archives are not accepted in chat. Upload PDF, DOCX, TXT, MD, or images.');
        }

        $ext = in_array($clientExt, $allowedExts, true) ? $clientExt : $allowedExts[0];
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        $width = null;
        $height = null;

        if (in_array($ext, ['jpg', 'png', 'webp'], true)) {
            [$width, $height] = $this->inspectImageBinary($realPath, $detectedMime, $field);
        } elseif ($ext === 'pdf') {
            $this->inspectPdfBinary($realPath, $field);
        } elseif ($ext === 'docx') {
            $this->inspectDocxArchive($realPath, $field);
            $detectedMime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
        } elseif (in_array($ext, ['txt', 'md'], true)) {
            $this->inspectPlainTextFile($realPath, $field);
            $detectedMime = $ext === 'md' ? 'text/markdown' : 'text/plain';
        }

        $sha256 = hash_file('sha256', $realPath) ?: hash('sha256', $rawName.(string) $sizeBytes);

        return [
            'original_name' => $rawName,
            'safe_storage_name' => Str::lower((string) Str::ulid()).'.'.$ext,
            'detected_mime' => $detectedMime,
            'extension' => $ext,
            'size_bytes' => $sizeBytes,
            'sha256' => $sha256,
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Validate an uploaded Admin Media Gallery image BEFORE storing to disk.
     *
     * @return array{
     *     detected_mime: string,
     *     extension: string,
     *     width: int,
     *     height: int,
     *     size_bytes: int,
     *     sha256: string
     * }
     */
    public function inspectMediaImage(UploadedFile $file, string $field = 'file'): array
    {
        $realPath = $this->requireReadablePath($file, $field);
        $rawName = $this->sanitizeDisplayName($file->getClientOriginalName(), $field);
        $this->rejectDangerousFilename($rawName, $field);

        $detectedMime = $this->detectMime($realPath);
        if (! isset(self::IMAGE_MIMES[$detectedMime])) {
            $this->fail($field, 'Only genuine JPEG, PNG, or WebP images are permitted.');
        }

        [$width, $height] = $this->inspectImageBinary($realPath, $detectedMime, $field);
        $sizeBytes = (int) ($file->getSize() ?: filesize($realPath));

        return [
            'detected_mime' => $detectedMime,
            'extension' => self::IMAGE_MIMES[$detectedMime],
            'width' => $width,
            'height' => $height,
            'size_bytes' => $sizeBytes,
            'sha256' => hash_file('sha256', $realPath) ?: '',
        ];
    }

    /**
     * Validate an uploaded CV PDF document before storage.
     *
     * @return array{original_name: string, size_bytes: int, sha256: string}
     */
    public function inspectCvPdf(UploadedFile $file, string $field = 'cv_pdf'): array
    {
        $realPath = $this->requireReadablePath($file, $field);
        $rawName = $this->sanitizeDisplayName($file->getClientOriginalName(), $field);
        $this->rejectDangerousFilename($rawName, $field);

        $detectedMime = $this->detectMime($realPath);
        if ($detectedMime !== 'application/pdf') {
            $this->fail($field, 'Uploaded CV must have genuine application/pdf magic bytes.');
        }

        $this->inspectPdfBinary($realPath, $field);

        if (! str_ends_with(strtolower($rawName), '.pdf')) {
            $rawName .= '.pdf';
        }

        return [
            'original_name' => $rawName,
            'size_bytes' => (int) ($file->getSize() ?: filesize($realPath)),
            'sha256' => hash_file('sha256', $realPath) ?: '',
        ];
    }

    /**
     * Validate a seller marketplace release artifact (.zip, .tar, .gz, .pdf) against
     * MIME spoofing, Zip-Slip, Zip-Bombs, and active PDF exploits.
     *
     * @return array{original_name: string, detected_mime: string, extension: string, size_bytes: int, sha256: string}
     */
    public function inspectSellerArtifact(UploadedFile $file, string $field = 'artifact'): array
    {
        $realPath = $this->requireReadablePath($file, $field);
        $rawName = $this->sanitizeDisplayName($file->getClientOriginalName(), $field);
        $this->rejectDangerousFilename($rawName, $field);

        $detectedMime = $this->detectMime($realPath);
        if (! isset(self::ARTIFACT_MIMES[$detectedMime])) {
            $this->fail($field, 'Release artifact failed binary magic-byte inspection. Allowed: ZIP, TAR, GZ, or PDF.');
        }

        $ext = self::ARTIFACT_MIMES[$detectedMime][0];
        if ($ext === 'zip') {
            $this->inspectZipSafety($realPath, self::MAX_ZIP_ENTRIES, self::MAX_ZIP_UNCOMPRESSED_BYTES, $field);
        } elseif ($ext === 'pdf') {
            $this->inspectPdfBinary($realPath, $field);
        } elseif ($ext === 'gz') {
            $magic = @file_get_contents($realPath, false, null, 0, 2);
            if ($magic !== "\x1f\x8b") {
                $this->fail($field, 'Invalid GZIP binary header.');
            }
        }

        return [
            'original_name' => $rawName,
            'detected_mime' => $detectedMime,
            'extension' => $ext,
            'size_bytes' => (int) ($file->getSize() ?: filesize($realPath)),
            'sha256' => hash_file('sha256', $realPath) ?: '',
        ];
    }

    private function requireReadablePath(UploadedFile $file, string $field): string
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath) || ! is_readable($realPath)) {
            $this->fail($field, 'Uploaded file could not be read safely.');
        }

        return $realPath;
    }

    private function detectMime(string $realPath): string
    {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($realPath);

        return is_string($mime) ? strtolower(trim($mime)) : 'application/octet-stream';
    }

    private function sanitizeDisplayName(string $raw, string $field): string
    {
        if (str_contains($raw, "\0") || preg_match('/[\x00-\x1F\x7F]/', $raw) === 1) {
            $this->fail($field, 'Filename contains invalid control or null bytes.');
        }

        $base = basename(str_replace('\\', '/', $raw));
        $clean = preg_replace('/[^A-Za-z0-9._ -]+/', '-', trim($base)) ?? '';
        $clean = ltrim($clean, '. ');

        if ($clean === '' || str_contains($clean, '..')) {
            $this->fail($field, 'Invalid filename detected.');
        }

        return mb_substr($clean, 0, 140);
    }

    /**
     * Block double-extension attacks (e.g., payload.php.png, shell.phtml.pdf) and dotfiles.
     */
    private function rejectDangerousFilename(string $filename, string $field): void
    {
        $segments = array_values(array_filter(explode('.', strtolower($filename)), static fn (string $s): bool => $s !== ''));
        if (count($segments) < 2) {
            $this->fail($field, 'Uploaded file must include a valid file extension.');
        }

        // Inspect every extension segment after the base stem (including intermediate segments like `.php.pdf`)
        for ($i = 1, $len = count($segments); $i < $len; $i++) {
            if (in_array($segments[$i], self::FORBIDDEN_EXTENSIONS, true)) {
                $this->fail($field, "Blocked dangerous file extension (.{$segments[$i]}).");
            }
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function inspectImageBinary(string $realPath, string $detectedMime, string $field): array
    {
        $info = @getimagesize($realPath);
        if (! is_array($info) || $info['mime'] !== $detectedMime) {
            $this->fail($field, 'Image binary structure failed verification (possible spoofed or corrupted file).');
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width < 1 || $height < 1 || $width > self::MAX_IMAGE_WIDTH || $height > self::MAX_IMAGE_HEIGHT) {
            $this->fail($field, sprintf('Image dimensions must be between 1×1 and %d×%d pixels.', self::MAX_IMAGE_WIDTH, self::MAX_IMAGE_HEIGHT));
        }

        // Scan binary payload for embedded PHP / HTML / SVG polyglot signatures
        $sample = @file_get_contents($realPath, false, null, 0, 1048576);
        if (is_string($sample) && preg_match('/<\?(php|=)|<script\b|<svg\b|javascript:/i', $sample) === 1) {
            $this->fail($field, 'Image rejected: suspicious embedded script or polyglot payload detected.');
        }

        return [$width, $height];
    }

    private function inspectPdfBinary(string $realPath, string $field): void
    {
        $header = @file_get_contents($realPath, false, null, 0, 5);
        if (! is_string($header) || $header !== '%PDF-') {
            $this->fail($field, 'Uploaded PDF is missing a valid %PDF- binary header.');
        }

        $bytes = @file_get_contents($realPath, false, null, 0, 5242880);
        if (! is_string($bytes) || $bytes === '') {
            $this->fail($field, 'PDF content could not be inspected.');
        }

        // Reject active PDF script / launch / auto-execution exploit primitives & PHP polyglots
        if (preg_match('/\/(JavaScript|JS|Launch|OpenAction|AA|RichMedia|XFA|EmbeddedFile)\b|<\?php/i', $bytes) === 1) {
            $this->fail($field, 'PDF rejected: active script, auto-launch action, or embedded executable payload detected.');
        }
    }

    private function inspectDocxArchive(string $realPath, string $field): void
    {
        $this->inspectZipSafety($realPath, self::MAX_DOCX_ENTRIES, self::MAX_DOCX_UNCOMPRESSED_BYTES, $field);

        $zip = new ZipArchive;
        if ($zip->open($realPath) !== true) {
            $this->fail($field, 'DOCX archive could not be opened safely.');
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('word/document.xml') === false) {
                $this->fail($field, 'Uploaded DOCX is not a valid Word document.');
            }

            // Reject XXE DOCTYPE/ENTITY declarations inside every XML entry
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (! is_string($entryName) || ! str_ends_with(strtolower($entryName), '.xml')) {
                    continue;
                }
                $xml = $zip->getFromIndex($i, 2097152);
                if (is_string($xml) && preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $xml) === 1) {
                    $this->fail($field, 'DOCX rejected: XML DTD / external entity declaration detected (XXE blocked).');
                }
            }
        } finally {
            $zip->close();
        }
    }

    private function inspectZipSafety(string $realPath, int $maxEntries, int $maxUncompressed, string $field): void
    {
        $magic = @file_get_contents($realPath, false, null, 0, 4);
        if (! is_string($magic) || ! str_starts_with($magic, "PK\x03\x04")) {
            $this->fail($field, 'Archive is missing valid ZIP binary magic bytes.');
        }

        $zip = new ZipArchive;
        if ($zip->open($realPath) !== true) {
            $this->fail($field, 'Archive could not be opened or is corrupted.');
        }

        try {
            if ($zip->numFiles < 1 || $zip->numFiles > $maxEntries) {
                $this->fail($field, "Archive entry count exceeds safety limit ({$maxEntries} files max).");
            }

            $totalUncompressed = 0;
            $totalCompressed = 0;

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (! is_array($stat)) {
                    $this->fail($field, 'Archive metadata could not be verified.');
                }

                $entryName = (string) $stat['name'];
                // Zip-Slip path traversal guard
                if (
                    $entryName === ''
                    || str_contains($entryName, "\0")
                    || str_contains($entryName, '..')
                    || str_starts_with($entryName, '/')
                    || str_starts_with($entryName, '\\')
                    || preg_match('/^[A-Za-z]:/', $entryName) === 1
                ) {
                    $this->fail($field, 'Archive rejected: Zip-Slip path traversal entry detected.');
                }

                $uncomp = max(0, (int) $stat['size']);
                $comp = max(1, (int) $stat['comp_size']);
                $totalUncompressed += $uncomp;
                $totalCompressed += $comp;

                if ($totalUncompressed > $maxUncompressed) {
                    $this->fail($field, 'Archive rejected: uncompressed size exceeds Zip-Bomb safety threshold.');
                }

                // Check extreme compression ratio on substantial entries
                if ($uncomp > 262144 && ($uncomp / $comp) > self::MAX_ZIP_RATIO) {
                    $this->fail($field, 'Archive rejected: suspicious Zip-Bomb compression ratio detected.');
                }
            }

            if ($totalUncompressed > 524288 && ($totalUncompressed / max(1, $totalCompressed)) > self::MAX_ZIP_RATIO) {
                $this->fail($field, 'Archive rejected: overall compression ratio exceeds Zip-Bomb safety threshold.');
            }
        } finally {
            $zip->close();
        }
    }

    private function inspectPlainTextFile(string $realPath, string $field): void
    {
        $raw = @file_get_contents($realPath, false, null, 0, 2097152);
        if (! is_string($raw) || trim($raw) === '') {
            $this->fail($field, 'Text document is empty or unreadable.');
        }

        if (str_contains($raw, "\0") || ! mb_check_encoding($raw, 'UTF-8')) {
            $this->fail($field, 'Text document must be valid UTF-8 with no binary null bytes.');
        }

        if (preg_match('/<\?(php|=)|<script\b/i', $raw) === 1) {
            $this->fail($field, 'Text document rejected: executable PHP or script tags are not permitted.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }
}

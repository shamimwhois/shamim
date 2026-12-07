<?php

declare(strict_types=1);

namespace App\Services\AiBrain;

use App\Services\Security\AiPromptSafetyGuard;
use DOMDocument;
use Throwable;
use ZipArchive;

/**
 * Pure-PHP, zero-exec, XXE-safe client document text extractor.
 *
 * Extracts clean requirement prose from verified TXT, MD, DOCX, and PDF files
 * (never invoking shell binaries like pdftotext), scrubs injection delimiters,
 * and caps extracted text length safely.
 */
final readonly class AiDocumentParser
{
    private const int MAX_EXTRACTED_CHARS = 6000;

    public function __construct(
        private AiPromptSafetyGuard $safety,
    ) {}

    /**
     * Extract sanitized requirement text from an already-validated file path.
     *
     * @return array{text: string, risk_score: int, flags: list<string>}
     */
    public function extractText(string $realPath, string $extension, string $originalName, ?int $width = null, ?int $height = null): array
    {
        $ext = strtolower($extension);

        $raw = match ($ext) {
            'txt', 'md' => $this->readTextFile($realPath),
            'docx' => $this->extractDocxText($realPath),
            'pdf' => $this->extractPdfText($realPath),
            'jpg', 'jpeg', 'png', 'webp' => sprintf(
                'Visual wireframe / reference image uploaded: %s%s. Ask the client which screens, layout elements, or workflows in this image are highest priority.',
                $originalName,
                ($width !== null && $height !== null) ? " ({$width}×{$height}px)" : '',
            ),
            default => '',
        };

        $sanitized = $this->safety->sanitizeUntrustedText($raw, self::MAX_EXTRACTED_CHARS);
        $risk = $this->safety->assessRisk($sanitized);

        return [
            'text' => $sanitized,
            'risk_score' => $risk['score'],
            'flags' => $risk['flags'],
        ];
    }

    private function readTextFile(string $realPath): string
    {
        $bytes = @file_get_contents($realPath, false, null, 0, 131072);

        return is_string($bytes) ? trim($bytes) : '';
    }

    /**
     * XXE-hardened DOCX XML reader (LIBXML_NONET + explicit DOCTYPE/ENTITY rejection).
     */
    private function extractDocxText(string $realPath): string
    {
        $zip = new ZipArchive;
        if ($zip->open($realPath) !== true) {
            return '';
        }

        try {
            $xml = $zip->getFromName('word/document.xml', 1048576);
            if (! is_string($xml) || $xml === '') {
                return '';
            }

            if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $xml) === 1) {
                return '';
            }

            $dom = new DOMDocument('1.0', 'UTF-8');
            $previous = libxml_use_internal_errors(true);
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);

            if (! $loaded) {
                return '';
            }

            $paragraphs = [];
            foreach ($dom->getElementsByTagName('p') as $pNode) {
                $line = trim(preg_replace('/\s+/u', ' ', (string) $pNode->textContent) ?? '');
                if ($line !== '') {
                    $paragraphs[] = $line;
                }
                if (count($paragraphs) >= 180) {
                    break;
                }
            }

            if ($paragraphs !== []) {
                return implode("\n", $paragraphs);
            }

            return trim(preg_replace('/\s+/u', ' ', (string) $dom->textContent) ?? '');
        } catch (Throwable) {
            return '';
        } finally {
            $zip->close();
        }
    }

    /**
     * Safe pure-PHP PDF text stream extractor (supports uncompressed & FlateDecode text blocks).
     */
    private function extractPdfText(string $realPath): string
    {
        $raw = @file_get_contents($realPath, false, null, 0, 3145728);
        if (! is_string($raw) || $raw === '') {
            return '';
        }

        $chunks = [];

        // Extract text from compressed and uncompressed PDF stream objects
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $streams)) {
            $count = 0;
            foreach ($streams[1] as $streamData) {
                if (++$count > 80) {
                    break;
                }

                $decoded = $streamData;
                if (strlen($streamData) <= 524288) {
                    $inflated = @gzuncompress($streamData);
                    if (is_string($inflated) && $inflated !== '') {
                        $decoded = $inflated;
                    } else {
                        $inflated2 = @gzinflate($streamData);
                        if (is_string($inflated2) && $inflated2 !== '') {
                            $decoded = $inflated2;
                        }
                    }
                }

                $extracted = $this->extractTextOperators($decoded);
                if ($extracted !== '') {
                    $chunks[] = $extracted;
                }
            }
        }

        // Also check direct inline text blocks outside streams (simple generated PDFs)
        if ($chunks === []) {
            $inline = $this->extractTextOperators($raw);
            if ($inline !== '') {
                $chunks[] = $inline;
            }
        }

        $text = trim(preg_replace('/\s+/u', ' ', implode("\n", $chunks)) ?? '');

        return mb_substr($text, 0, self::MAX_EXTRACTED_CHARS);
    }

    private function extractTextOperators(string $content): string
    {
        $parts = [];

        // Match TJ arrays like [(Hello ) -10 (World)] TJ and Tj strings like (Hello World) Tj
        if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)\s*Tj/s', $content, $matches)) {
            foreach ($matches[1] as $token) {
                $parts[] = $this->unescapePdfLiteral($token);
            }
        }

        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $content, $arrayMatches)) {
            foreach ($arrayMatches[1] as $arrBody) {
                if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)/s', $arrBody, $inner)) {
                    $parts[] = implode('', array_map($this->unescapePdfLiteral(...), $inner[1]));
                }
            }
        }

        $joined = trim(implode(' ', array_filter($parts, static fn (string $s): bool => trim($s) !== '')));
        // Ensure valid UTF-8 printable text
        $joined = preg_replace('/[^\P{C}\n\t]+/u', ' ', mb_convert_encoding($joined, 'UTF-8', 'UTF-8')) ?? '';

        return trim($joined);
    }

    private function unescapePdfLiteral(string $literal): string
    {
        return str_replace(
            ['\\n', '\\r', '\\t', '\\(', '\\)', '\\\\'],
            ["\n", ' ', ' ', '(', ')', '\\'],
            $literal,
        );
    }
}

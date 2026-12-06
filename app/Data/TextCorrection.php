<?php

namespace App\Data;

use App\Enums\CorrectionType;

/**
 * A single correction suggested by the copy editor.
 *
 * Offsets are stored as **UTF-16 code-unit indices**, matching JavaScript's
 * `String.prototype.slice()` and `<textarea>.selectionStart/End` so multi-byte
 * characters (em-dashes, curly quotes, accents, emoji) never drift when
 * applying corrections in the browser.
 */
readonly class TextCorrection
{
    /**
     * @param  string  $original  The exact substring to replace.
     * @param  string  $replacement  What to replace it with.
     * @param  int  $start  UTF-16 code-unit offset of the span start in the source.
     * @param  int  $end  UTF-16 code-unit offset of the span end in the source.
     */
    public function __construct(
        public string $original,
        public string $replacement,
        public CorrectionType $type,
        public string $explanation,
        public int $start,
        public int $end,
    ) {}

    /**
     * Build a correction from the model's structured output.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, string $source): ?self
    {
        $original = trim((string) ($data['original'] ?? ''));
        $replacement = (string) ($data['replacement'] ?? '');

        if ($original === '' || $original === $replacement) {
            return null;
        }

        $type = CorrectionType::tryFrom((string) ($data['type'] ?? ''));

        if ($type === null) {
            return null;
        }

        $sourceUtf16 = (string) mb_convert_encoding($source, 'UTF-16LE', 'UTF-8');
        $originalUtf16 = (string) mb_convert_encoding($original, 'UTF-16LE', 'UTF-8');
        $sourceUnits = intdiv(strlen($sourceUtf16), 2);
        $originalUnits = intdiv(strlen($originalUtf16), 2);

        $start = isset($data['start']) && is_numeric($data['start']) ? (int) $data['start'] : -1;
        $end = $start >= 0 && isset($data['end']) && is_numeric($data['end']) ? (int) $data['end'] : -1;

        $offsetsTrustworthy = $start >= 0
            && $end > $start
            && ($end - $start) === $originalUnits
            && $end <= $sourceUnits
            && substr($sourceUtf16, $start * 2, $originalUnits * 2) === $originalUtf16;

        if (! $offsetsTrustworthy) {
            $bytePosition = strpos($source, $original);

            if ($bytePosition === false) {
                return null;
            }

            $prefixUtf16 = (string) mb_convert_encoding(substr($source, 0, $bytePosition), 'UTF-16LE', 'UTF-8');
            $start = intdiv(strlen($prefixUtf16), 2);
            $end = $start + $originalUnits;
        }

        return new self(
            original: $original,
            replacement: $replacement,
            type: $type,
            explanation: trim((string) ($data['explanation'] ?? '')),
            start: $start,
            end: $end,
        );
    }

    /**
     * Whether this suggestion is a mechanical fix rather than a judgement call.
     */
    public function isMechanical(): bool
    {
        return $this->type->isMechanical();
    }

    /**
     * A stable identity for this suggestion across re-renders.
     */
    public function id(): string
    {
        return substr(hash('xxh128', $this->type->value.'|'.$this->start.'|'.$this->original.'|'.$this->replacement), 0, 16);
    }

    /**
     * Get this correction as an array for JSON transport.
     *
     * @return array{id: string, original: string, replacement: string, type: string, type_label: string, explanation: string, start: int, end: int, mechanical: bool}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id(),
            'original' => $this->original,
            'replacement' => $this->replacement,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'explanation' => $this->explanation,
            'start' => $this->start,
            'end' => $this->end,
            'mechanical' => $this->isMechanical(),
        ];
    }
}

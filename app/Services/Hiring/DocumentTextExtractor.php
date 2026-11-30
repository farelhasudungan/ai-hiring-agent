<?php

namespace App\Services\Hiring;

use App\Models\ApplicationDocument;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

class DocumentTextExtractor
{
    private const MAX_TEXT_LENGTH = 25000;

    public function extract(ApplicationDocument $document, bool $force = false): ?string
    {
        if (! $force
            && $document->parsing_status === 'success'
            && filled($document->parsed_text)
            && ! $this->looksCorrupted((string) $document->parsed_text)) {
            return (string) $document->parsed_text;
        }

        if (! $this->isSupported($document)) {
            return null;
        }

        try {
            $disk = Storage::disk();

            if (! $disk->fileExists($document->file_path)) {
                $this->markFailed($document, 'Berkas dokumen tidak ditemukan di penyimpanan.');

                return null;
            }

            $contents = $disk->get($document->file_path);

            if (! is_string($contents) || $contents === '') {
                $this->markFailed($document, 'Berkas dokumen kosong atau tidak dapat dibaca.');

                return null;
            }

            $rawText = $this->extractByType($document, $contents);
            $cleaned = $this->cleanText($rawText);

            if ($cleaned === '') {
                $this->markFailed($document, 'Teks tidak dapat diekstrak dari dokumen (kemungkinan berkas hasil scan gambar).');

                return null;
            }

            $document->parsed_text = $cleaned;
            $document->parsing_status = 'success';
            $document->error_message = null;
            $document->save();

            return $cleaned;
        } catch (Throwable $exception) {
            report($exception);
            $this->markFailed($document, 'Gagal membaca dokumen: '.Str::limit($exception->getMessage(), 200));

            return null;
        }
    }

    public function extractFromPdfBytes(string $bytes): string
    {
        $objects = $this->parsePdfObjects($bytes);

        // 1. Parse all ToUnicode CMap streams indexed by object number.
        /** @var array<int, array{code_bytes: int, map: array<string, string>}> $cmapsByObj */
        $cmapsByObj = [];

        foreach ($objects as $objNum => $object) {
            if ($object['stream'] === null) {
                continue;
            }

            if ($this->isBinaryNonTextStream($object['dict'])) {
                continue;
            }

            $decoded = $this->decompressPdfStream($object['stream'], $object['dict']);

            if (str_contains($decoded, 'begincmap') || str_contains($decoded, 'beginbfchar') || str_contains($decoded, 'beginbfrange')) {
                $cmapsByObj[$objNum] = $this->parseCMap($decoded);
            }
        }

        // 2. Map Font object numbers -> ToUnicode CMap object numbers.
        /** @var array<int, int> $fontObjToCmapObj */
        $fontObjToCmapObj = [];

        foreach ($objects as $objNum => $object) {
            if (preg_match('/\/ToUnicode\s+(\d+)\s+\d+\s+R/', $object['dict'], $m)) {
                $cmapObj = (int) $m[1];

                if (isset($cmapsByObj[$cmapObj])) {
                    $fontObjToCmapObj[$objNum] = $cmapObj;
                }
            }
        }

        // 3. Map Font resource aliases (e.g. "F8", "C2_0") -> CMap data.
        /** @var array<string, array{code_bytes: int, map: array<string, string>}> $fontAliasToCmap */
        $fontAliasToCmap = $this->buildFontAliasToCmap($objects, $fontObjToCmapObj, $cmapsByObj, $bytes);

        // 4. Extract text from content streams (skipping images, fonts, metadata, and CMap streams).
        $chunks = [];

        foreach ($objects as $objNum => $object) {
            if ($object['stream'] === null || isset($cmapsByObj[$objNum])) {
                continue;
            }

            if ($this->isBinaryNonTextStream($object['dict'])) {
                continue;
            }

            $decoded = $this->decompressPdfStream($object['stream'], $object['dict']);

            if (str_contains($decoded, 'begincmap')) {
                continue;
            }

            $text = $this->extractPdfTextOperators($decoded, $fontAliasToCmap);

            if ($text !== '') {
                $chunks[] = $text;
            }
        }

        // Fallback for minimal synthetic PDFs whose BT..ET lives outside standard object headers.
        if ($chunks === []) {
            $direct = $this->extractPdfTextOperators($bytes, $fontAliasToCmap);

            if ($direct !== '') {
                $chunks[] = $direct;
            }
        }

        return implode("\n\n", $chunks);
    }

    public function extractFromDocxBytes(string $bytes): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'roku_docx_');

        if ($tempPath === false) {
            return '';
        }

        try {
            file_put_contents($tempPath, $bytes);

            $zip = new ZipArchive();

            if ($zip->open($tempPath) !== true) {
                return '';
            }

            $xml = $zip->getFromName('word/document.xml');
            $zip->close();

            if (! is_string($xml) || $xml === '') {
                return '';
            }

            $dom = new DOMDocument();
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

            if (! $loaded) {
                return '';
            }

            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

            $paragraphs = [];
            $nodes = $xpath->query('//w:body//w:p');

            if ($nodes !== false) {
                foreach ($nodes as $paragraph) {
                    $line = '';
                    $runs = $xpath->query('.//w:t | .//w:tab | .//w:br', $paragraph);

                    if ($runs !== false) {
                        foreach ($runs as $node) {
                            $line .= match ($node->localName) {
                                'tab' => ' ',
                                'br' => "\n",
                                default => $node->textContent,
                            };
                        }
                    }

                    $trimmed = trim($line);

                    if ($trimmed !== '') {
                        $paragraphs[] = $trimmed;
                    }
                }
            }

            return implode("\n", $paragraphs);
        } finally {
            @unlink($tempPath);
        }
    }

    protected function isSupported(ApplicationDocument $document): bool
    {
        $mime = Str::lower((string) $document->mime_type);
        $ext = Str::lower(pathinfo((string) $document->file_name, PATHINFO_EXTENSION));

        return in_array($mime, [
            'application/pdf',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'text/plain',
        ], true) || in_array($ext, ['pdf', 'docx', 'txt'], true);
    }

    protected function extractByType(ApplicationDocument $document, string $bytes): string
    {
        $mime = Str::lower((string) $document->mime_type);
        $ext = Str::lower(pathinfo((string) $document->file_name, PATHINFO_EXTENSION));

        if ($mime === 'text/plain' || $ext === 'txt') {
            return $bytes;
        }

        if ($mime === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' || $ext === 'docx') {
            return $this->extractFromDocxBytes($bytes);
        }

        return $this->extractFromPdfBytes($bytes);
    }

    /**
     * Parse indirect PDF objects (`N G obj ... endobj`) into dictionary + optional raw stream.
     *
     * @return array<int, array{dict: string, stream: ?string}>
     */
    protected function parsePdfObjects(string $bytes): array
    {
        $objects = [];

        if (! preg_match_all('/(?<![0-9])(\d+)\s+\d+\s+obj\b(.*?)endobj/s', $bytes, $matches, PREG_SET_ORDER)) {
            return [];
        }

        foreach ($matches as $match) {
            $objNum = (int) $match[1];
            $body = $match[2];

            if (preg_match('/^(.*?)stream(?:\r\n|\n|\r)(.*?)(?:\r\n|\n|\r)?endstream/s', $body, $streamMatch)) {
                $objects[$objNum] = [
                    'dict' => $streamMatch[1],
                    'stream' => $streamMatch[2],
                ];
            } else {
                $objects[$objNum] = [
                    'dict' => $body,
                    'stream' => null,
                ];
            }
        }

        // Also unpack PDF 1.5+ compressed object streams (/Type /ObjStm) if present.
        foreach ($objects as $object) {
            if ($object['stream'] === null || ! preg_match('/\/Type\s*\/ObjStm\b/', $object['dict'])) {
                continue;
            }

            if (! preg_match('/\/First\s+(\d+)/', $object['dict'], $firstMatch)) {
                continue;
            }

            $decoded = $this->decompressPdfStream($object['stream'], $object['dict']);
            $firstOffset = (int) $firstMatch[1];

            if ($firstOffset <= 0 || $firstOffset >= strlen($decoded)) {
                continue;
            }

            $header = trim(substr($decoded, 0, $firstOffset));
            $content = substr($decoded, $firstOffset);
            $tokens = preg_split('/\s+/', $header) ?: [];
            $pairs = [];

            for ($i = 0; $i + 1 < count($tokens); $i += 2) {
                $pairs[] = [(int) $tokens[$i], (int) $tokens[$i + 1]];
            }

            foreach ($pairs as $idx => [$innerObjNum, $offset]) {
                $nextOffset = $pairs[$idx + 1][1] ?? strlen($content);
                $slice = substr($content, $offset, max(0, $nextOffset - $offset));

                if (! isset($objects[$innerObjNum])) {
                    $objects[$innerObjNum] = [
                        'dict' => $slice,
                        'stream' => null,
                    ];
                }
            }
        }

        return $objects;
    }

    /**
     * @param  array<int, array{dict: string, stream: ?string}>  $objects
     * @param  array<int, int>  $fontObjToCmapObj
     * @param  array<int, array{code_bytes: int, map: array<string, string>}>  $cmapsByObj
     * @return array<string, array{code_bytes: int, map: array<string, string>}>
     */
    protected function buildFontAliasToCmap(array $objects, array $fontObjToCmapObj, array $cmapsByObj, string $bytes): array
    {
        $fontAliasToCmap = [];
        $sources = array_map(static fn (array $o): string => $o['dict'], $objects);
        $sources[] = $bytes;

        foreach ($sources as $dict) {
            // Direct /Font << /F8 142 0 R /F9 143 0 R >>
            if (preg_match_all('/\/Font\s*<<(.*?)>>/s', $dict, $fontDicts)) {
                foreach ($fontDicts[1] as $entries) {
                    if (preg_match_all('/\/([A-Za-z0-9_+.-]+)\s+(\d+)\s+\d+\s+R/', $entries, $pairs, PREG_SET_ORDER)) {
                        foreach ($pairs as $pair) {
                            $alias = $pair[1];
                            $fontObj = (int) $pair[2];

                            if (isset($fontObjToCmapObj[$fontObj])) {
                                $fontAliasToCmap[$alias] = $cmapsByObj[$fontObjToCmapObj[$fontObj]];
                            }
                        }
                    }
                }
            }

            // Indirect /Font 12 0 R -> look up object 12
            if (preg_match_all('/\/Font\s+(\d+)\s+\d+\s+R/', $dict, $indirectRefs)) {
                foreach ($indirectRefs[1] as $refId) {
                    $refObj = $objects[(int) $refId]['dict'] ?? '';

                    if ($refObj !== '' && preg_match_all('/\/([A-Za-z0-9_+.-]+)\s+(\d+)\s+\d+\s+R/', $refObj, $pairs, PREG_SET_ORDER)) {
                        foreach ($pairs as $pair) {
                            $alias = $pair[1];
                            $fontObj = (int) $pair[2];

                            if (isset($fontObjToCmapObj[$fontObj])) {
                                $fontAliasToCmap[$alias] = $cmapsByObj[$fontObjToCmapObj[$fontObj]];
                            }
                        }
                    }
                }
            }

            // Standalone font dictionary object (e.g. << /F8 142 0 R /F9 143 0 R >>)
            if (preg_match_all('/\/([A-Za-z0-9_+.-]+)\s+(\d+)\s+\d+\s+R/', $dict, $pairs, PREG_SET_ORDER)) {
                foreach ($pairs as $pair) {
                    $alias = $pair[1];
                    $refObjNum = (int) $pair[2];

                    if (! isset($fontAliasToCmap[$alias]) && isset($fontObjToCmapObj[$refObjNum])) {
                        $fontAliasToCmap[$alias] = $cmapsByObj[$fontObjToCmapObj[$refObjNum]];
                    }
                }
            }
        }

        return $fontAliasToCmap;
    }

    /**
     * Parse Adobe ToUnicode CMap (`begincodespacerange`, `beginbfchar`, `beginbfrange`).
     *
     * @return array{code_bytes: int, map: array<string, string>}
     */
    protected function parseCMap(string $cmap): array
    {
        $codeBytes = 2;
        $map = [];

        if (preg_match('/begincodespacerange\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/s', $cmap, $rangeMatch)) {
            $hexLen = strlen($rangeMatch[1]);
            $codeBytes = max(1, (int) ceil($hexLen / 2));
        }

        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $bfCharBlocks)) {
            foreach ($bfCharBlocks[1] as $block) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $entries, PREG_SET_ORDER)) {
                    foreach ($entries as $entry) {
                        $srcKey = strtoupper($entry[1]);
                        $codeBytes = max(1, (int) ceil(strlen($srcKey) / 2));
                        $map[$srcKey] = $this->utf16HexToUtf8($entry[2]);
                    }
                }
            }
        }

        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $bfRangeBlocks)) {
            foreach ($bfRangeBlocks[1] as $block) {
                // Format 1: <start> <end> <destStart>
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $ranges, PREG_SET_ORDER)) {
                    foreach ($ranges as $range) {
                        $start = (int) hexdec($range[1]);
                        $end = (int) hexdec($range[2]);
                        $dest = (int) hexdec($range[3]);
                        $srcLen = strlen($range[1]);
                        $destLen = max(4, strlen($range[3]));

                        for ($code = $start; $code <= $end && ($code - $start) < 2048; $code++) {
                            $srcHex = strtoupper(str_pad(dechex($code), $srcLen, '0', STR_PAD_LEFT));
                            $destHex = str_pad(dechex($dest + ($code - $start)), $destLen, '0', STR_PAD_LEFT);
                            $map[$srcHex] = $this->utf16HexToUtf8($destHex);
                        }
                    }
                }

                // Format 2: <start> <end> [<u1> <u2> ...]
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*\[(.*?)\]/s', $block, $arrayRanges, PREG_SET_ORDER)) {
                    foreach ($arrayRanges as $range) {
                        $start = (int) hexdec($range[1]);
                        $end = (int) hexdec($range[2]);
                        $srcLen = strlen($range[1]);

                        if (preg_match_all('/<([0-9A-Fa-f]+)>/', $range[3], $destItems)) {
                            foreach ($destItems[1] as $offset => $destHex) {
                                $code = $start + $offset;

                                if ($code > $end) {
                                    break;
                                }

                                $srcHex = strtoupper(str_pad(dechex($code), $srcLen, '0', STR_PAD_LEFT));
                                $map[$srcHex] = $this->utf16HexToUtf8($destHex);
                            }
                        }
                    }
                }
            }
        }

        return [
            'code_bytes' => $codeBytes,
            'map' => $map,
        ];
    }

    protected function utf16HexToUtf8(string $hex): string
    {
        $clean = preg_replace('/\s+/', '', $hex) ?? '';

        if ($clean === '') {
            return '';
        }

        if (strlen($clean) % 2 !== 0) {
            $clean = '0'.$clean;
        }

        $binary = hex2bin($clean);

        if ($binary === false) {
            return '';
        }

        if (strlen($binary) === 1) {
            return mb_convert_encoding($binary, 'UTF-8', 'ISO-8859-1');
        }

        $utf8 = @mb_convert_encoding($binary, 'UTF-8', 'UTF-16BE');

        return is_string($utf8) ? $utf8 : '';
    }

    protected function isBinaryNonTextStream(string $dict): bool
    {
        return (bool) preg_match('/\/(Subtype\s*\/Image|DCTDecode|JPXDecode|JBIG2Decode|CCITTFaxDecode|FontFile\d?|Type\s*\/XRef|Type\s*\/Metadata|Subtype\s*\/XML|N\s+\d+\s+\/Alternate)/i', $dict);
    }

    protected function decompressPdfStream(string $stream, string $dict): string
    {
        if (! str_contains($dict, '/FlateDecode')) {
            return $stream;
        }

        $trimmed = ltrim($stream, "\r\n");

        foreach (['gzuncompress', 'gzinflate'] as $fn) {
            $result = @$fn($trimmed);

            if (is_string($result) && $result !== '') {
                return $result;
            }
        }

        return $stream;
    }

    /**
     * Extract text fragments with full CTM (`q`/`Q`/`cm`) and text matrix (`Tm`/`Td`/`TD`/`T*`)
     * coordinate tracking so multi-column / out-of-order PDFs (Canva, Chrome, Google Docs)
     * are reassembled in accurate visual top-to-bottom, left-to-right reading order.
     *
     * @param  array<string, array{code_bytes: int, map: array<string, string>}>  $fontAliasToCmap
     */
    protected function extractPdfTextOperators(string $content, array $fontAliasToCmap): string
    {
        if (! str_contains($content, 'BT') && ! str_contains($content, 'Tj') && ! str_contains($content, 'TJ')) {
            return '';
        }

        $identity = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
        $ctm = $identity;
        $ctmStack = [];
        $inText = false;
        $tm = $identity;
        $tlm = $identity;
        $leading = 14.0;
        $activeCmap = null;

        /** @var list<array{x: float, y: float, scale: float, text: string, seq: int}> $fragments */
        $fragments = [];
        $currentText = '';
        $currentX = 0.0;
        $currentY = 0.0;
        $currentScale = 1.0;
        $hasCurrentPos = false;
        $seq = 0;
        $negativeYScaleCount = 0;
        $positiveYScaleCount = 0;

        $flush = static function () use (&$fragments, &$currentText, &$currentX, &$currentY, &$currentScale, &$hasCurrentPos, &$seq): void {
            $trimmed = trim($currentText);

            if ($trimmed !== '') {
                $fragments[] = [
                    'x' => $currentX,
                    'y' => $currentY,
                    'scale' => $currentScale,
                    'text' => $trimmed,
                    'seq' => $seq++,
                ];
            }

            $currentText = '';
            $hasCurrentPos = false;
        };

        $pattern = '/(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s+(cm|Tm)\b'
            .'|\/([A-Za-z0-9_+.-]+)\s+([0-9.+-]+)\s+Tf\b'
            .'|\[((?:[^\[\]]|\((?:\\\\.|[^\\\\)])*\))*)\]\s*TJ'
            .'|\(((?:\\\\.|[^\\\\)])*)\)\s*(Tj|\'|")'
            .'|<([0-9A-Fa-f\s]+)>\s*Tj'
            .'|(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s+(Td|TD)\b'
            .'|(-?\d+(?:\.\d+)?)\s+TL\b'
            .'|\b(q|Q|BT|ET|T\*)\b/s';

        if (! preg_match_all($pattern, $content, $ops, PREG_SET_ORDER)) {
            return '';
        }

        foreach ($ops as $op) {
            // Graphics state & text block delimiters: q, Q, BT, ET, T*
            if (($op[18] ?? '') !== '') {
                switch ($op[18]) {
                    case 'q':
                        $ctmStack[] = $ctm;
                        break;
                    case 'Q':
                        $ctm = array_pop($ctmStack) ?? $identity;
                        break;
                    case 'BT':
                        $flush();
                        $inText = true;
                        $tm = $identity;
                        $tlm = $identity;
                        break;
                    case 'ET':
                        $flush();
                        $inText = false;
                        break;
                    case 'T*':
                        if ($inText) {
                            $flush();
                            $tlm = $this->multiplyMatrices([1.0, 0.0, 0.0, 1.0, 0.0, -$leading], $tlm);
                            $tm = $tlm;
                        }
                        break;
                }

                continue;
            }

            // Matrix ops: cm (CTM) or Tm (Text matrix)
            if (($op[7] ?? '') !== '') {
                $matrix = [
                    (float) $op[1], (float) $op[2], (float) $op[3],
                    (float) $op[4], (float) $op[5], (float) $op[6],
                ];

                if ($op[7] === 'cm') {
                    $ctm = $this->multiplyMatrices($matrix, $ctm);
                } elseif ($inText) {
                    $flush();
                    $tm = $matrix;
                    $tlm = $matrix;
                }

                continue;
            }

            // Text leading (TL)
            if (($op[17] ?? '') !== '') {
                $leading = (float) $op[17];

                continue;
            }

            // Font selection (/F8 14 Tf)
            if (($op[8] ?? '') !== '') {
                $activeCmap = $fontAliasToCmap[$op[8]] ?? null;

                continue;
            }

            // Relative text positioning (Td / TD)
            if (($op[16] ?? '') !== '') {
                if ($inText) {
                    $tx = (float) $op[14];
                    $ty = (float) $op[15];

                    if ($op[16] === 'TD') {
                        $leading = -$ty;
                    }

                    if (abs($ty) > 1.0) {
                        $flush();
                    }

                    $tlm = $this->multiplyMatrices([1.0, 0.0, 0.0, 1.0, $tx, $ty], $tlm);
                    $tm = $tlm;
                }

                continue;
            }

            // Text drawing ops: TJ, Tj/'/", <hex> Tj
            $piece = '';

            if (($op[10] ?? '') !== '') {
                $piece = $this->decodePdfArray($op[10], $activeCmap);
            } elseif (($op[11] ?? '') !== '') {
                if (($op[12] ?? '') === '\'' || ($op[12] ?? '') === '"') {
                    $flush();
                    $tlm = $this->multiplyMatrices([1.0, 0.0, 0.0, 1.0, 0.0, -$leading], $tlm);
                    $tm = $tlm;
                }

                $piece = $this->decodePdfLiteralBytes($op[11], $activeCmap);
            } elseif (($op[13] ?? '') !== '') {
                $piece = $this->decodePdfHexString($op[13], $activeCmap);
            }

            if ($piece !== '') {
                if (! $hasCurrentPos) {
                    $final = $this->multiplyMatrices($tm, $ctm);
                    $currentX = $final[4];
                    $currentY = $final[5];
                    $currentScale = max(0.25, abs($final[0]));

                    if ($final[3] < 0) {
                        $negativeYScaleCount++;
                    } else {
                        $positiveYScaleCount++;
                    }

                    $hasCurrentPos = true;
                }

                $currentText .= $piece;
            }
        }

        $flush();

        if ($fragments === []) {
            return '';
        }

        $yGrowsDown = $negativeYScaleCount > $positiveYScaleCount;

        return $this->assembleVisualLines($fragments, $yGrowsDown);
    }

    /**
     * Multiply two 2D PDF affine transformation matrices `[a, b, c, d, e, f]` (`m1 * m2`).
     *
     * @param  array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}  $m1
     * @param  array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}  $m2
     * @return array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}
     */
    protected function multiplyMatrices(array $m1, array $m2): array
    {
        return [
            $m1[0] * $m2[0] + $m1[1] * $m2[2],
            $m1[0] * $m2[1] + $m1[1] * $m2[3],
            $m1[2] * $m2[0] + $m1[3] * $m2[2],
            $m1[2] * $m2[1] + $m1[3] * $m2[3],
            $m1[4] * $m2[0] + $m1[5] * $m2[2] + $m2[4],
            $m1[4] * $m2[1] + $m1[5] * $m2[3] + $m2[5],
        ];
    }

    /**
     * Group positioned text fragments into visual rows (top-to-bottom, left-to-right).
     *
     * @param  list<array{x: float, y: float, scale: float, text: string, seq: int}>  $fragments
     */
    protected function assembleVisualLines(array $fragments, bool $yGrowsDown = false): string
    {
        $rowTolerance = 4.0 * max(1.0, $fragments[0]['scale'] ?? 1.0);

        usort($fragments, static function (array $a, array $b) use ($yGrowsDown, $rowTolerance): int {
            if (abs($a['y'] - $b['y']) > $rowTolerance) {
                return $yGrowsDown ? ($a['y'] <=> $b['y']) : ($b['y'] <=> $a['y']);
            }

            if (abs($a['x'] - $b['x']) > 1.0) {
                return $a['x'] <=> $b['x'];
            }

            return $a['seq'] <=> $b['seq'];
        });

        /** @var list<array{y: float, items: list<array{x: float, y: float, scale: float, text: string, seq: int}>}> $rows */
        $rows = [];

        foreach ($fragments as $fragment) {
            $placed = false;

            if ($rows !== []) {
                $lastIdx = count($rows) - 1;

                if (abs($rows[$lastIdx]['y'] - $fragment['y']) <= $rowTolerance) {
                    $rows[$lastIdx]['items'][] = $fragment;
                    $placed = true;
                }
            }

            if (! $placed) {
                $rows[] = [
                    'y' => $fragment['y'],
                    'items' => [$fragment],
                ];
            }
        }

        $lines = [];

        foreach ($rows as $row) {
            $items = $row['items'];
            usort($items, static fn (array $a, array $b): int => $a['x'] <=> $b['x'] ?: $a['seq'] <=> $b['seq']);

            $line = '';
            $prevX = null;
            $prevLen = 0;

            foreach ($items as $item) {
                if ($line === '') {
                    $line = $item['text'];
                } else {
                    $scale = max(1.0, $item['scale']);
                    $estimatedPrevEnd = ($prevX ?? 0.0) + ($prevLen * 5.0 * $scale);
                    $gap = $item['x'] - $estimatedPrevEnd;
                    $separator = $gap > (45.0 * $scale) ? ' | ' : ($gap > (1.5 * $scale) ? ' ' : '');
                    $line .= $separator.$item['text'];
                }

                $prevX = $item['x'];
                $prevLen = mb_strlen($item['text']);
            }

            $trimmed = trim($line);

            if ($trimmed !== '') {
                $lines[] = $trimmed;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array{code_bytes: int, map: array<string, string>}|null  $cmap
     */
    protected function decodePdfArray(string $arrayContent, ?array $cmap): string
    {
        $result = '';

        if (preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)|<([0-9A-Fa-f\s]+)>|(-?\d+(?:\.\d+)?)/', $arrayContent, $parts, PREG_SET_ORDER)) {
            foreach ($parts as $part) {
                if (($part[1] ?? '') !== '') {
                    $result .= $this->decodePdfLiteralBytes($part[1], $cmap);
                } elseif (($part[2] ?? '') !== '') {
                    $result .= $this->decodePdfHexString($part[2], $cmap);
                } elseif (($part[3] ?? '') !== '' && (float) $part[3] < -120) {
                    $result .= ' ';
                }
            }
        }

        return $result;
    }

    /**
     * Unescape a PDF literal string into raw bytes, then decode via CMap (if CIDFont) or WinAnsi.
     *
     * @param  array{code_bytes: int, map: array<string, string>}|null  $cmap
     */
    protected function decodePdfLiteralBytes(string $raw, ?array $cmap): string
    {
        $bytes = '';
        $length = strlen($raw);

        for ($i = 0; $i < $length; $i++) {
            $ch = $raw[$i];

            if ($ch !== '\\') {
                $bytes .= $ch;

                continue;
            }

            if ($i + 1 >= $length) {
                break;
            }

            $next = $raw[++$i];

            if ($next === "\r" || $next === "\n") {
                if ($next === "\r" && $i + 1 < $length && $raw[$i + 1] === "\n") {
                    $i++;
                }

                continue;
            }

            if ($next >= '0' && $next <= '7') {
                $octal = $next;

                for ($k = 0; $k < 2 && $i + 1 < $length; $k++) {
                    $peek = $raw[$i + 1];

                    if ($peek >= '0' && $peek <= '7') {
                        $octal .= $peek;
                        $i++;
                    } else {
                        break;
                    }
                }

                $bytes .= chr((int) octdec($octal) & 0xFF);

                continue;
            }

            $bytes .= match ($next) {
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'b' => "\x08",
                'f' => "\x0C",
                '(' => '(',
                ')' => ')',
                '\\' => '\\',
                default => $next,
            };
        }

        if ($cmap !== null && $cmap['map'] !== []) {
            return $this->mapBytesWithCMap($bytes, $cmap);
        }

        return $bytes;
    }

    /**
     * @param  array{code_bytes: int, map: array<string, string>}|null  $cmap
     */
    protected function decodePdfHexString(string $hex, ?array $cmap): string
    {
        $clean = preg_replace('/\s+/', '', $hex) ?? '';

        if ($clean === '') {
            return '';
        }

        if (strlen($clean) % 2 !== 0) {
            $clean .= '0';
        }

        $binary = hex2bin($clean);

        if ($binary === false) {
            return '';
        }

        if ($cmap !== null && $cmap['map'] !== []) {
            return $this->mapBytesWithCMap($binary, $cmap);
        }

        if (str_starts_with($binary, "\xFE\xFF")) {
            $converted = @mb_convert_encoding(substr($binary, 2), 'UTF-8', 'UTF-16BE');

            return is_string($converted) ? $converted : '';
        }

        return $binary;
    }

    /**
     * @param  array{code_bytes: int, map: array<string, string>}  $cmap
     */
    protected function mapBytesWithCMap(string $bytes, array $cmap): string
    {
        $step = max(1, $cmap['code_bytes']);
        $hex = strtoupper(bin2hex($bytes));
        $chunkLen = $step * 2;
        $out = '';

        for ($i = 0; $i < strlen($hex); $i += $chunkLen) {
            $codeHex = substr($hex, $i, $chunkLen);

            if (strlen($codeHex) < $chunkLen) {
                break;
            }

            if (isset($cmap['map'][$codeHex])) {
                $out .= $cmap['map'][$codeHex];
            } elseif ($step === 2 && isset($cmap['map'][substr($codeHex, 2, 2)])) {
                $out .= $cmap['map'][substr($codeHex, 2, 2)];
            }
        }

        return $out;
    }

    protected function cleanText(string $text): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $text) ?? $text;
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
        $text = trim($text);

        return Str::substr($text, 0, self::MAX_TEXT_LENGTH);
    }

    protected function looksCorrupted(string $text): bool
    {
        $stripped = preg_replace('/\s+/u', '', $text) ?? '';
        $total = mb_strlen($stripped);

        if ($total < 20) {
            return false;
        }

        $readable = preg_match_all('/[\p{L}\p{N}.,;:!?@#%&()\[\]\/+\-_=|"\'–—•]/u', $stripped);

        return is_int($readable) && ($readable / $total) < 0.7;
    }

    protected function markFailed(ApplicationDocument $document, string $message): void
    {
        $document->parsing_status = 'failed';
        $document->error_message = $message;
        $document->save();
    }
}

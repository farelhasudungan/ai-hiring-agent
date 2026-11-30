<?php

namespace App\Support;

/**
 * Partitions untrusted model output into fenced code blocks for the read-only
 * code panel. The source text itself is always escaped before rendering.
 */
final class CodeBlockExtractor
{
    private const FENCE_PATTERN = '/```([^\n`]*)\r?\n(.*?)```/s';

    /** Languages bundled into the frontend highlighter. */
    private const KNOWN_LANGUAGES = [
<<<<<<< HEAD
        'php', 'javascript', 'typescript', 'xml', 'css', 'json', 'bash', 'python', 'sql', 'csharp',
=======
        'php', 'javascript', 'typescript', 'xml', 'css', 'json', 'bash', 'python', 'sql',
>>>>>>> 909817468844d1b770976988193e86bfd55fe033
    ];

    /** @var array<string, string> */
    private const ALIASES = [
        'html' => 'xml',
        'js' => 'javascript',
        'jsx' => 'javascript',
        'ts' => 'typescript',
        'tsx' => 'typescript',
        'sh' => 'bash',
        'shell' => 'bash',
        'py' => 'python',
<<<<<<< HEAD
        'cs' => 'csharp',
        'c#' => 'csharp',
=======
>>>>>>> 909817468844d1b770976988193e86bfd55fe033
    ];

    /**
     * @return array<int, array{language: string, label: string, code: string}>
     */
    public static function extract(string $content): array
    {
        if (! str_contains($content, '```')) {
            return [];
        }

        preg_match_all(self::FENCE_PATTERN, $content, $matches, PREG_SET_ORDER);

        $blocks = [];

        foreach ($matches as $match) {
<<<<<<< HEAD
            $block = self::buildBlock($match[1], $match[2]);

            if ($block !== null) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /**
     * Partition assistant output into ordered prose and code-block segments so
     * the chat bubble can show an in-place jump link to the Code Visualizer.
     *
     * @return array<int, array{type: 'text', text: string}|array{type: 'code', index: int, label: string, language: string, code: string, lines: int}>
     */
    public static function segments(string $content): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);

        if (! str_contains($normalized, '```')) {
            $trimmed = trim($normalized);

            return $trimmed === '' ? [] : [['type' => 'text', 'text' => $trimmed]];
        }

        preg_match_all(self::FENCE_PATTERN, $normalized, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);

        if ($matches === []) {
            $trimmed = trim($normalized);

            return $trimmed === '' ? [] : [['type' => 'text', 'text' => $trimmed]];
        }

        $segments = [];
        $cursor = 0;
        $codeIndex = 0;

        foreach ($matches as $match) {
            [$fullMatch, $offset] = $match[0];
            self::appendTextSegment($segments, substr($normalized, $cursor, $offset - $cursor));
            $cursor = $offset + strlen($fullMatch);

            $block = self::buildBlock($match[1][0], $match[2][0]);

            if ($block === null) {
                continue;
            }

            $segments[] = [
                'type' => 'code',
                'index' => $codeIndex,
                'label' => $block['label'],
                'language' => $block['language'],
                'code' => $block['code'],
                'lines' => substr_count($block['code'], "\n") + 1,
            ];
            $codeIndex++;
        }

        self::appendTextSegment($segments, substr($normalized, $cursor));

        return $segments;
=======
            $code = rtrim(str_replace("\r\n", "\n", $match[2]), "\n");

            if (trim($code) === '') {
                continue;
            }

            $label = self::label($match[1]);

            $blocks[] = [
                'label' => $label,
                'language' => self::highlightLanguage($label),
                'code' => $code,
            ];
        }

        return $blocks;
>>>>>>> 909817468844d1b770976988193e86bfd55fe033
    }

    /**
     * Conversation text with the fenced blocks removed, so the bubble does not
     * repeat what the code panel already shows.
     */
    public static function textWithoutCode(string $content): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $text = preg_replace(self::FENCE_PATTERN, '', $normalized) ?? $normalized;
<<<<<<< HEAD

        return self::cleanTextChunk($text);
    }

    /**
     * @return array{label: string, language: string, code: string}|null
     */
    private static function buildBlock(string $rawLabel, string $rawCode): ?array
    {
        $code = rtrim(str_replace("\r\n", "\n", $rawCode), "\n");

        if (trim($code) === '') {
            return null;
        }

        $label = self::label($rawLabel);

        return [
            'label' => $label,
            'language' => self::highlightLanguage($label),
            'code' => $code,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $segments
     */
    private static function appendTextSegment(array &$segments, string $rawText): void
    {
        $cleaned = self::cleanTextChunk($rawText);

        if ($cleaned === '') {
            return;
        }

        $lastIndex = array_key_last($segments);

        if ($lastIndex !== null && $segments[$lastIndex]['type'] === 'text') {
            $segments[$lastIndex]['text'] .= "\n\n".$cleaned;

            return;
        }

        $segments[] = ['type' => 'text', 'text' => $cleaned];
    }

    private static function cleanTextChunk(string $text): string
    {
        $collapsedWhitespace = preg_replace("/\n[ \t]+(?=\n)/", "\n", $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $collapsedWhitespace) ?? $collapsedWhitespace);
=======
        $text = preg_replace("/\n[ \t]+(?=\n)/", "\n", $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
>>>>>>> 909817468844d1b770976988193e86bfd55fe033
    }

    /**
     * Normalize a fence label so it can only ever be plain display text.
     */
    private static function label(string $raw): string
    {
        $firstToken = strtok(trim($raw), " \t") ?: '';
        $label = strtolower((string) preg_replace('/[^a-z0-9+#]/i', '', $firstToken));

        return $label === '' ? 'text' : $label;
    }

    private static function highlightLanguage(string $label): string
    {
        $language = self::ALIASES[$label] ?? $label;

        return in_array($language, self::KNOWN_LANGUAGES, true) ? $language : 'plaintext';
    }
}

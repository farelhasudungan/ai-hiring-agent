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
        'php', 'javascript', 'typescript', 'xml', 'css', 'json', 'bash', 'python', 'sql',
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
    }

    /**
     * Conversation text with the fenced blocks removed, so the bubble does not
     * repeat what the code panel already shows.
     */
    public static function textWithoutCode(string $content): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $text = preg_replace(self::FENCE_PATTERN, '', $normalized) ?? $normalized;
        $text = preg_replace("/\n[ \t]+(?=\n)/", "\n", $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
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

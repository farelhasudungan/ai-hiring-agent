<?php

namespace App\Support;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;

/**
 * Renders untrusted assistant markdown into escaped, link-safe HTML.
 */
final class ChatMarkdown
{
    public static function toHtml(string $markdown): HtmlString
    {
        $normalized = trim(str_replace(["\r\n", "\r"], "\n", $markdown));

        if ($normalized === '') {
            return new HtmlString('');
        }

        $html = Str::markdown(
            $normalized,
            [
                'html_input' => 'escape',
                'allow_unsafe_links' => false,
                'max_nesting_level' => 25,
                'renderer' => [
                    'soft_break' => "<br>\n",
                ],
                'external_link' => [
                    'internal_hosts' => [],
                    'open_in_new_window' => true,
                    'nofollow' => 'external',
                    'noopener' => 'external',
                    'noreferrer' => 'external',
                ],
            ],
            [
                new ExternalLinkExtension(),
            ],
        );

        return new HtmlString(trim($html));
    }
}

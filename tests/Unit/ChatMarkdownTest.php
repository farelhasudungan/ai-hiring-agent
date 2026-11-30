<?php

use App\Support\ChatMarkdown;

test('it renders headings, ordered and unordered lists, bold text, and inline code', function () {
    $markdown = <<<'MD'
### Penjelasan:
1. **`using System;`**
Mengimpor namespace `System`.

- `static`: Metode statis.
- Versi baru mendukung **top-level statements**.
MD;

    $html = ChatMarkdown::toHtml($markdown)->toHtml();

    expect($html)
        ->toContain('<h3>Penjelasan:</h3>')
        ->toContain('<ol>')
        ->toContain('<strong><code>using System;</code></strong><br>')
        ->toContain('<ul>')
        ->toContain('<li><code>static</code>: Metode statis.</li>')
        ->toContain('<strong>top-level statements</strong>');
});

test('it escapes raw html and blocks unsafe link schemes', function () {
    $html = ChatMarkdown::toHtml("<img src=x onerror=alert(1)>\n\n[klik](javascript:alert(1))")->toHtml();

    expect($html)
        ->not->toContain('<img src=x onerror=alert(1)>')
        ->not->toContain('javascript:')
        ->toContain('&lt;img src=x onerror=alert(1)&gt;');
});

test('it marks external links safely', function () {
    $html = ChatMarkdown::toHtml('[Docs](https://learn.microsoft.com/dotnet/csharp)')->toHtml();

    expect($html)
        ->toContain('href="https://learn.microsoft.com/dotnet/csharp"')
        ->toContain('target="_blank"')
        ->toContain('rel="nofollow noopener noreferrer"');
});

test('it returns an empty html string for blank input', function () {
    expect(ChatMarkdown::toHtml("  \r\n  ")->toHtml())->toBe('');
});

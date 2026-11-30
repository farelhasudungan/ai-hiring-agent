<?php

use App\Support\CodeBlockExtractor;

test('it extracts a php fenced block', function () {
    $blocks = CodeBlockExtractor::extract("Berikut contohnya:\n\n```php\nclass CandidateController\n{\n}\n```\n");

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]['label'])->toBe('php')
        ->and($blocks[0]['language'])->toBe('php')
        ->and($blocks[0]['code'])->toBe("class CandidateController\n{\n}");
});

test('it extracts javascript and normalizes common aliases', function () {
    $blocks = CodeBlockExtractor::extract("```js\nconst a = 1;\n```\n\n```sh\nnpm run build\n```");

    expect($blocks)->toHaveCount(2)
        ->and($blocks[0]['label'])->toBe('js')
        ->and($blocks[0]['language'])->toBe('javascript')
        ->and($blocks[1]['language'])->toBe('bash');
});

test('it extracts multiple blocks from one response in order', function () {
    $blocks = CodeBlockExtractor::extract(
        "```php\necho 1;\n```\n\nTeks di antara blok.\n\n```sql\nselect 1;\n```\n\n```json\n{}\n```"
    );

    expect($blocks)->toHaveCount(3)
        ->and(array_column($blocks, 'language'))->toBe(['php', 'sql', 'json']);
});

test('it handles unlabeled fences as plain text', function () {
    $blocks = CodeBlockExtractor::extract("```\nplain output\n```");

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]['label'])->toBe('text')
        ->and($blocks[0]['language'])->toBe('plaintext');
});

test('unknown language labels are shown but never highlighted as a grammar', function () {
    $blocks = CodeBlockExtractor::extract("```brainfuck\n+++\n```");

    expect($blocks[0]['label'])->toBe('brainfuck')
        ->and($blocks[0]['language'])->toBe('plaintext');
});

test('language labels cannot smuggle markup into the attribute', function () {
    $blocks = CodeBlockExtractor::extract("```\"><script>alert(1)</script>\nbody\n```");

    expect($blocks[0]['label'])->not->toContain('<')
        ->and($blocks[0]['label'])->not->toContain('"')
        ->and($blocks[0]['language'])->toBe('plaintext');
});

test('it returns nothing for a response without code', function () {
    expect(CodeBlockExtractor::extract('Rekomendasi: lanjutkan ke tahap wawancara.'))->toBe([]);
});

test('an unclosed fence is ignored instead of being executed or half-rendered', function () {
    expect(CodeBlockExtractor::extract("```php\nunterminated"))->toBe([]);
});

test('an empty fenced block is ignored', function () {
    expect(CodeBlockExtractor::extract("```php\n\n```"))->toBe([]);
});

test('code content is preserved verbatim apart from trailing newlines', function () {
    $blocks = CodeBlockExtractor::extract("```html\n<script>alert(1)</script>\n```");

    expect($blocks[0]['code'])->toBe('<script>alert(1)</script>');
});

test('every challenge language maps to a highlightable grammar', function (string $fence, string $expected) {
    $blocks = CodeBlockExtractor::extract("```{$fence}\nplaceholder\n```");

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]['label'])->toBe($fence)
        ->and($blocks[0]['language'])->toBe($expected);
})->with([
    ['php', 'php'],
    ['javascript', 'javascript'],
    ['typescript', 'typescript'],
    ['html', 'xml'],
    ['css', 'css'],
    ['json', 'json'],
    ['bash', 'bash'],
    ['python', 'python'],
    ['sql', 'sql'],
<<<<<<< HEAD
    ['csharp', 'csharp'],
]);

test('csharp aliases map to the csharp grammar', function (string $fence) {
    $blocks = CodeBlockExtractor::extract("```{$fence}\nConsole.WriteLine();\n```");

    expect($blocks)->toHaveCount(1)
        ->and($blocks[0]['language'])->toBe('csharp');
})->with(['cs', 'c#']);

=======
]);

>>>>>>> 909817468844d1b770976988193e86bfd55fe033
test('a mixed response keeps every block with its own language', function () {
    $response = <<<'MD'
Berikut beberapa contoh:

```php
echo "php";
```

```javascript
console.log('js');
```

```html
<p>html</p>
```

```css
.a { color: red; }
```

```json
{"a":1}
```

```python
print("python")
```

```sql
select 1;
```
MD;

    $blocks = CodeBlockExtractor::extract($response);

    expect(array_column($blocks, 'language'))->toBe([
        'php', 'javascript', 'xml', 'css', 'json', 'python', 'sql',
    ])
        ->and(array_column($blocks, 'code'))->toBe([
            'echo "php";',
            "console.log('js');",
            '<p>html</p>',
            '.a { color: red; }',
            '{"a":1}',
            'print("python")',
            'select 1;',
        ]);
});

test('textWithoutCode drops fenced blocks but keeps the surrounding prose', function () {
    $text = CodeBlockExtractor::textWithoutCode(
        "Berikut implementasinya:\n\n```php\nclass A {}\n```\n\nTerima kasih."
    );

    expect($text)->toBe("Berikut implementasinya:\n\nTerima kasih.");
});

test('textWithoutCode collapses CRLF and whitespace-only lines around removed blocks', function () {
    $text = CodeBlockExtractor::textWithoutCode(
        "Berikut implementasinya:\r\n\r\n```php\r\nclass A {}\r\n```\r\n   \r\n```sql\r\nselect 1;\r\n```\r\n\r\nTerima kasih."
    );

    expect($text)->toBe("Berikut implementasinya:\n\nTerima kasih.");
});
<<<<<<< HEAD

test('segments partitions prose and indexed code blocks in order', function () {
    $segments = CodeBlockExtractor::segments(
        "Berikut contohnya:\n\n```csharp\nConsole.WriteLine(\"Hello\");\n```\n\n### Penjelasan:\n1. Baris pertama"
    );

    expect($segments)->toHaveCount(3)
        ->and($segments[0])->toBe(['type' => 'text', 'text' => 'Berikut contohnya:'])
        ->and($segments[1])->toBe([
            'type' => 'code',
            'index' => 0,
            'label' => 'csharp',
            'language' => 'csharp',
            'code' => 'Console.WriteLine("Hello");',
            'lines' => 1,
        ])
        ->and($segments[2])->toBe(['type' => 'text', 'text' => "### Penjelasan:\n1. Baris pertama"]);
});
=======
>>>>>>> 909817468844d1b770976988193e86bfd55fe033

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

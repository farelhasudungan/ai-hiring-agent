<?php

use App\Services\Intake\DriveLink;

test('supported google drive file links resolve to their file id', function (string $url, string $downloadUrl) {
    expect(DriveLink::parse($url)?->downloadUrl())->toBe($downloadUrl);
})->with([
    'file view link' => ['https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUv/view?usp=sharing', 'https://drive.google.com/uc?export=download&id=1AbCdEfGhIjKlMnOpQrStUv'],
    'file link with account segment' => ['https://drive.google.com/file/u/0/d/1AbCdEfGhIjKlMnOpQrStUv/view', 'https://drive.google.com/uc?export=download&id=1AbCdEfGhIjKlMnOpQrStUv'],
    'open link' => ['https://drive.google.com/open?id=1AbCdEfGhIjKlMnOpQrStUv', 'https://drive.google.com/uc?export=download&id=1AbCdEfGhIjKlMnOpQrStUv'],
    'uc link' => ['https://drive.google.com/uc?id=1AbCdEfGhIjKlMnOpQrStUv&export=download', 'https://drive.google.com/uc?export=download&id=1AbCdEfGhIjKlMnOpQrStUv'],
    'google docs document' => ['https://docs.google.com/document/d/1AbCdEfGhIjKlMnOpQrStUv/edit', 'https://docs.google.com/document/d/1AbCdEfGhIjKlMnOpQrStUv/export?format=pdf'],
]);

test('links that are not a single drive file are rejected', function (string $url) {
    expect(DriveLink::parse($url))->toBeNull();
})->with([
    'folder' => ['https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOpQrStUv'],
    'spreadsheet' => ['https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUv/edit'],
    'other host' => ['https://example.com/file/d/1AbCdEfGhIjKlMnOpQrStUv/view'],
    'lookalike host' => ['https://drive.google.com.evil.test/file/d/1AbCdEfGhIjKlMnOpQrStUv/view'],
    'credentials trick' => ['https://drive.google.com@evil.test/file/d/1AbCdEfGhIjKlMnOpQrStUv/view'],
    'plain http' => ['http://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUv/view'],
    'id with injected characters' => ['https://drive.google.com/open?id=abc/../../etc'],
    'not a url' => ['see attached'],
]);

test('a drive folder is still recognised as a drive url', function () {
    expect(DriveLink::isDriveUrl('https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOpQrStUv'))->toBeTrue()
        ->and(DriveLink::isDriveUrl('https://example.com/cv.pdf'))->toBeFalse();
});

test('folder links are told apart from other unsupported drive links', function (string $url, bool $isFolder) {
    expect(DriveLink::isFolderUrl($url))->toBe($isFolder);
})->with([
    'folder' => ['https://drive.google.com/drive/folders/1AbCdEfGhIjKlMnOpQrStUv?usp=sharing', true],
    'folder with account segment' => ['https://drive.google.com/drive/u/1/folders/1AbCdEfGhIjKlMnOpQrStUv', true],
    'legacy folder view' => ['https://drive.google.com/folderview?id=1AbCdEfGhIjKlMnOpQrStUv', true],
    'single file' => ['https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUv/view', false],
    'spreadsheet' => ['https://docs.google.com/spreadsheets/d/1AbCdEfGhIjKlMnOpQrStUv/edit', false],
    'other host' => ['https://example.com/drive/folders/1AbCdEfGhIjKlMnOpQrStUv', false],
]);

<?php

namespace App\Services\Intake;

/**
 * A link to a single Google Drive file or Google Docs document.
 *
 * Only the file id is taken from user supplied URLs; every URL that is
 * requested is rebuilt from that id, so a sheet can never point the
 * application at an arbitrary host.
 */
final readonly class DriveLink
{
    private const HOSTS = ['drive.google.com', 'docs.google.com'];

    private const ID_PATTERN = '[A-Za-z0-9_-]{10,}';

    private function __construct(
        public string $fileId,
        public bool $isGoogleDocument,
    ) {}

    /**
     * Whether the URL points at Google Drive or Docs at all, supported or not.
     */
    public static function isDriveUrl(string $url): bool
    {
        $parts = parse_url(trim($url));

        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && in_array(strtolower($parts['host'] ?? ''), self::HOSTS, true);
    }

    /**
     * Whether the URL points at a Google Drive folder rather than a single file.
     */
    public static function isFolderUrl(string $url): bool
    {
        if (! self::isDriveUrl($url)) {
            return false;
        }

        $path = (string) (parse_url(trim($url), PHP_URL_PATH) ?? '');

        return preg_match('#^/drive/(?:u/\d+/)?folders/#', $path) === 1 || $path === '/folderview';
    }

    /**
     * Returns null for anything that is not a single downloadable file, such as folders.
     */
    public static function parse(string $url): ?self
    {
        if (! self::isDriveUrl($url)) {
            return null;
        }

        $parts = parse_url(trim($url));
        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '';

        if ($host === 'docs.google.com') {
            return preg_match('#^/document/(?:u/\d+/)?d/('.self::ID_PATTERN.')(?:/|$)#', $path, $matches) === 1
                ? new self($matches[1], true)
                : null;
        }

        if (preg_match('#^/file/(?:u/\d+/)?d/('.self::ID_PATTERN.')(?:/|$)#', $path, $matches) === 1) {
            return new self($matches[1], false);
        }

        if (in_array($path, ['/open', '/uc'], true)) {
            parse_str($parts['query'] ?? '', $query);
            $id = $query['id'] ?? null;

            if (is_string($id) && preg_match('#^'.self::ID_PATTERN.'$#', $id) === 1) {
                return new self($id, false);
            }
        }

        return null;
    }

    /**
     * The link a person can open in a browser.
     */
    public function canonicalUrl(): string
    {
        return $this->isGoogleDocument
            ? "https://docs.google.com/document/d/{$this->fileId}/edit"
            : "https://drive.google.com/file/d/{$this->fileId}/view";
    }

    /**
     * The URL that returns the file content as a PDF when the file is shared publicly.
     */
    public function downloadUrl(): string
    {
        return $this->isGoogleDocument
            ? "https://docs.google.com/document/d/{$this->fileId}/export?format=pdf"
            : "https://drive.google.com/uc?export=download&id={$this->fileId}";
    }
}

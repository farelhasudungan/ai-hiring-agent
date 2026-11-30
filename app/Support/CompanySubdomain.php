<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Job;
use Illuminate\Support\Str;

class CompanySubdomain
{
    public const SLUG_REGEX = '/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/';

    public static function baseDomain(): string
    {
        $configured = config('tenancy.base_domain');

        if (is_string($configured) && trim($configured) !== '') {
            return Str::lower(trim($configured));
        }

        $host = parse_url((string) config('app.url', 'http://localhost'), PHP_URL_HOST);

        if (! is_string($host) || $host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return 'localhost';
        }

        return Str::lower($host);
    }

    /** @return list<string> */
    public static function reserved(): array
    {
        $reserved = config('tenancy.reserved_subdomains', []);

        return is_array($reserved)
            ? array_values(array_map(static fn (mixed $item): string => Str::lower((string) $item), $reserved))
            : [];
    }

    public static function isReserved(string $slug): bool
    {
        return in_array(Str::lower(trim($slug)), self::reserved(), true);
    }

    public static function normalize(string $value): string
    {
        $slug = Str::slug(Str::lower(trim($value)));
        $slug = Str::substr($slug, 0, 63);
        $slug = trim($slug, '-');

        return $slug;
    }

    public static function generateUnique(string $companyName, ?int $ignoreCompanyId = null): string
    {
        $base = self::normalize($companyName);

        if ($base === '' || self::isReserved($base)) {
            $base = $base === '' ? 'company' : Str::substr($base, 0, 54).'-careers';
        }

        $candidate = $base;
        $suffix = 2;

        while (self::isReserved($candidate) || self::slugExists($candidate, $ignoreCompanyId)) {
            $suffixText = '-'.$suffix;
            $candidate = Str::substr($base, 0, 63 - strlen($suffixText)).$suffixText;
            $suffix++;
        }

        return $candidate;
    }

    public static function hostFor(string $slug): string
    {
        return Str::lower($slug).'.'.self::baseDomain();
    }

    public static function rootUrl(string $path = '/'): string
    {
        $appUrl = (string) config('app.url', 'http://localhost');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'http';
        $port = parse_url($appUrl, PHP_URL_PORT);
        $portSegment = $port !== null && ! in_array([$scheme, (int) $port], [['http', 80], ['https', 443]], true)
            ? ':'.$port
            : '';

        $normalizedPath = '/'.ltrim($path, '/');
        $normalizedPath = $normalizedPath === '/' ? '' : $normalizedPath;

        return sprintf('%s://%s%s%s', $scheme, self::baseDomain(), $portSegment, $normalizedPath);
    }

    public static function portalUrl(Company $company, string $path = '/'): string
    {
        $appUrl = (string) config('app.url', 'http://localhost');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'http';
        $port = parse_url($appUrl, PHP_URL_PORT);
        $portSegment = $port !== null && ! in_array([$scheme, (int) $port], [['http', 80], ['https', 443]], true)
            ? ':'.$port
            : '';

        $normalizedPath = '/'.ltrim($path, '/');
        $normalizedPath = $normalizedPath === '/' ? '' : $normalizedPath;

        return sprintf('%s://%s%s%s', $scheme, self::hostFor($company->slug), $portSegment, $normalizedPath);
    }

    public static function jobUrl(Job $job): string
    {
        $company = $job->relationLoaded('company') ? $job->company : $job->company()->firstOrFail();

        return self::portalUrl($company, "/jobs/{$job->getKey()}");
    }

    public static function applyUrl(Job $job): string
    {
        $company = $job->relationLoaded('company') ? $job->company : $job->company()->firstOrFail();

        return self::portalUrl($company, "/jobs/{$job->getKey()}/apply");
    }

    protected static function slugExists(string $slug, ?int $ignoreCompanyId = null): bool
    {
        return Company::query()
            ->where('slug', $slug)
            ->when($ignoreCompanyId !== null, fn ($query) => $query->whereKeyNot($ignoreCompanyId))
            ->exists();
    }
}

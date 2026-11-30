<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Base Domain for Company Subdomains
    |--------------------------------------------------------------------------
    |
    | Each registered company gets a dedicated career portal subdomain at
    | {company_slug}.{base_domain} (for example, mercor.localhost or
    | mercor.myworkdayjobs.com). When null, the host from APP_URL is used,
    | falling back to "localhost" when APP_URL points to an IP address.
    |
    */

    'base_domain' => env('APP_TENANT_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Reserved Subdomains
    |--------------------------------------------------------------------------
    |
    | Subdomains that companies cannot claim so platform and infrastructure
    | hosts never collide with tenant career portals.
    |
    */

    'reserved_subdomains' => [
        'www',
        'admin',
        'api',
        'app',
        'auth',
        'login',
        'register',
        'mail',
        'smtp',
        'imap',
        'pop',
        'ftp',
        'cdn',
        'static',
        'assets',
        'media',
        'docs',
        'help',
        'support',
        'status',
        'blog',
        'staging',
        'stage',
        'dev',
        'test',
        'testing',
        'localhost',
        'roku',
    ],

];

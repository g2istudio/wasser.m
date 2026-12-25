<?php

namespace App\Support;

/** Does an e-mail address belong to a company's website? Used for brand requests; not tied to brands, so shops can use it too. */
class CompanyDomain
{
    /** Anyone can open a mailbox there. */
    private const FREE_MAIL = [
        'gmail.com', 'googlemail.com', 'gmx.de', 'gmx.net', 'gmx.at', 'gmx.ch', 'gmx.com', 'web.de', 'freenet.de', 't-online.de', 'arcor.de',
        'outlook.com', 'outlook.de', 'hotmail.com', 'hotmail.de', 'live.com', 'live.de', 'msn.com', 'yahoo.com', 'yahoo.de', 'ymail.com', 'aol.com', 'aol.de',
        'icloud.com', 'me.com', 'mac.com', 'proton.me', 'protonmail.com', 'pm.me', 'posteo.de', 'mailbox.org', 'mail.com', 'mail.de', 'email.de', 'zoho.com',
        'mail.ru', 'bk.ru', 'inbox.ru', 'list.ru', 'yandex.ru', 'yandex.com', 'ya.ru', 'rambler.ru', 'qq.com', '163.com', '126.com', 'orange.fr', 'libero.it', 'wp.pl', 'o2.pl',
    ];

    /** Pages on these hosts are no website of the company's own; subdomains included. */
    private const PLATFORMS = [
        'facebook.com', 'instagram.com', 'linkedin.com', 'youtube.com', 'tiktok.com', 'x.com', 'twitter.com', 'pinterest.com', 'linktr.ee',
        'amazon.de', 'amazon.com', 'ebay.de', 'ebay.com', 'etsy.com', 'alibaba.com', 'aliexpress.com', 'kaufland.de', 'otto.de',
        'myshopify.com', 'wixsite.com', 'wordpress.com', 'blogspot.com', 'jimdosite.com', 'jimdofree.com', 'webflow.io', 'github.io', 'google.com', 'wasser.market',
    ];

    /** "https://www.acme.de/shop" -> "acme.de"; null without a website of the company's own. */
    public static function host(?string $url): ?string
    {
        $url = trim((string) $url);
        $host = parse_url(preg_match('#^https?://#i', $url) ? $url : 'https://'.$url, PHP_URL_HOST);
        $host = preg_replace('/^www\./', '', self::ascii((string) $host));
        if (! str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) || self::listed($host, self::PLATFORMS) || self::listed($host, self::FREE_MAIL)) {
            return null;
        }

        return $host;
    }

    /** The address uses the website's domain, a subdomain of it, or the domain above it (shop.acme.de and info@acme.de). */
    public static function matches(?string $email, ?string $url): bool
    {
        $mail = self::ascii(substr(strrchr((string) $email, '@') ?: '', 1));
        $host = self::host($url);
        if ($host === null || ! str_contains($mail, '.') || self::listed($mail, self::FREE_MAIL)) {
            return false;
        }

        return $mail === $host || str_ends_with($mail, '.'.$host) || str_ends_with($host, '.'.$mail);
    }

    private static function listed(string $host, array $domains): bool
    {
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    private static function ascii(string $domain): string
    {
        $domain = rtrim(mb_strtolower(trim($domain)), '.');

        return function_exists('idn_to_ascii') && $domain !== '' ? (idn_to_ascii($domain) ?: $domain) : $domain;
    }
}

<?php

if (! function_exists('asset_url')) {
    /** Turn a stored asset path ("assets/img/x.jpg") or remote URL into a public URL. */
    function asset_url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        if (preg_match('#^(https?:)?//#i', $path)) {
            return $path;
        }

        return url(ltrim($path, '/'));
    }
}

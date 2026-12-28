<?php

if (! function_exists('storage_url')) {
    /**
     * URL publik file di disk "public". Memakai host request saat ini,
     * jadi tetap benar saat diakses lewat tunnel atau domain produksi.
     */
    function storage_url(?string $path): ?string
    {
        return $path ? asset('storage/'.ltrim($path, '/')) : null;
    }
}

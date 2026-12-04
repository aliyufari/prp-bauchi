<?php

/*
 * Only the keys that differ from the package defaults. Pages live in resources/js/pages
 * (lower case); the default "js/Pages" only works on case-insensitive disks (Windows, macOS).
 */
return [
    'page_paths' => [resource_path('js/pages')],

    'testing' => [
        'ensure_pages_exist' => true,
        'page_paths' => [resource_path('js/pages')],
        'page_extensions' => ['js', 'jsx', 'svelte', 'ts', 'tsx', 'vue'],
    ],
];

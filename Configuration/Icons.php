<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

// Content element and record type icons register themselves from each Content
// Block's assets/icon.svg; this file only adds the extension icon.
return [
    'webcon-templates-extension' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:webcon_templates/Resources/Public/Icons/Extension.svg',
    ],
];

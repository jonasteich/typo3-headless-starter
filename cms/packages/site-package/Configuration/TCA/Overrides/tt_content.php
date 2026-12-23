<?php

declare(strict_types=1);

defined('TYPO3') or die();

// The Core also allows PDF, TIFF and other files browsers do not show in a page.
$GLOBALS['TCA']['tt_content']['columns']['assets']['config']['allowed'] = 'common-image-types,mp4,webm,mp3,m4a,ogg,wav,youtube,vimeo';

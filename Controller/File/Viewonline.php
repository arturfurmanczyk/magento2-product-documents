<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Controller\File;

/**
 * Old "view online" URLs: same checks and counting as the download, but shown in the browser.
 */
class Viewonline extends Download
{
    protected const DISPOSITION = 'inline';
}

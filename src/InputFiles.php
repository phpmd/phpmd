<?php

/**
 * This file is part of PHP Mess Detector.
 *
 * Copyright (c) Manuel Pichler <mapi@phpmd.org>.
 * All rights reserved.
 *
 * Licensed under BSD License
 * For full copyright and license information, please see the LICENSE file.
 * Redistributions of files must retain the above copyright notice.
 *
 * @author Manuel Pichler <mapi@phpmd.org>
 * @copyright Manuel Pichler. All rights reserved.
 * @license https://opensource.org/licenses/bsd-license.php BSD License
 * @link http://phpmd.org/
 */

namespace PHPMD;

use PDepend\Input\Filter;

/**
 * Collects files accepted by the preceding input filters.
 *
 * @internal
 */
final class InputFiles implements Filter
{
    /** @var array<string, true> */
    private array $files = [];

    public function accept(string $relative, string $absolute): bool
    {
        // PDepend checks the final file list using absolute paths for both arguments.
        if ($relative === $absolute && !str_starts_with($absolute, 'php://')) {
            $this->files[$absolute] = true;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public function getFiles(): array
    {
        return array_keys($this->files);
    }
}

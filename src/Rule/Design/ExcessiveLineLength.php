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

namespace PHPMD\Rule\Design;

use PHPMD\AbstractNode;
use PHPMD\AbstractRule;
use PHPMD\Node\NodeInfo;
use PHPMD\Report;
use PHPMD\Rule\FileAware;
use PHPMD\RuleProperty\Threshold;
use PHPMD\RuleViolation;

/**
 * Reports physical source lines that exceed the configured length.
 */
final class ExcessiveLineLength extends AbstractRule implements FileAware
{
    #[Threshold('maximum')]
    public int $maximum = 120;

    public function apply(AbstractNode $node): void
    {
        // This rule is dispatched once per file.
    }

    public function applyToFile(string $fileName, Report $report): void
    {
        $source = fopen($fileName, 'rb');
        if ($source === false) {
            return;
        }

        try {
            $lineNumber = 0;
            while (($chunk = fgets($source)) !== false) {
                if (str_ends_with($chunk, "\r\n")) {
                    $chunk = substr($chunk, 0, -2);
                } elseif (str_ends_with($chunk, "\n") || str_ends_with($chunk, "\r")) {
                    $chunk = substr($chunk, 0, -1);
                }

                foreach (explode("\r", $chunk) as $line) {
                    $this->checkLine($report, $fileName, ++$lineNumber, $line);
                }
            }
        } finally {
            fclose($source);
        }
    }

    private function checkLine(Report $report, string $fileName, int $lineNumber, string $line): void
    {
        $bytes = strlen($line);
        if ($bytes <= $this->maximum) {
            return;
        }

        $characters = preg_match_all('/./us', $line);
        $length = $characters === false ? $bytes : $characters;
        if ($length <= $this->maximum) {
            return;
        }

        $location = new NodeInfo($fileName, null, null, null, null, $lineNumber, $lineNumber);
        $report->addRuleViolation(new RuleViolation($this, $location, [
            'message' => $this->getMessage(),
            'args' => [(string) $length, (string) $this->maximum],
        ], $length));
    }
}

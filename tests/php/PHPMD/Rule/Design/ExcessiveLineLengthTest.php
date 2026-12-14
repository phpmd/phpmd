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

use PHPMD\AbstractTestCase;
use PHPMD\Report;
use PHPMD\RuleViolation;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(ExcessiveLineLength::class)]
class ExcessiveLineLengthTest extends AbstractTestCase
{
    public function testReportsLongLinesWithPhysicalLineNumbers(): void
    {
        $file = self::createTempFileUri();
        file_put_contents(
            $file,
            "short\r\n"
            . str_repeat('é', 5) . "\n"
            . "123456\r"
            . "1234567\r\n"
            . "\xff" . str_repeat('a', 5) . "\n"
            . '123456'
        );

        $rule = new ExcessiveLineLength();
        $rule->maximum = 5;
        $rule->setMessage('Length {0}, maximum {1}');
        $report = new Report();
        $rule->applyToFile($file, $report);

        $violations = iterator_to_array($report->getRuleViolations());
        static::assertCount(4, $violations);
        static::assertSame([3, 4, 5, 6], array_map(
            static fn(RuleViolation $violation): int => $violation->getBeginLine(),
            $violations
        ));
        static::assertSame(
            ['Length 6, maximum 5', 'Length 7, maximum 5', 'Length 6, maximum 5', 'Length 6, maximum 5'],
            array_map(static fn(RuleViolation $violation): string => $violation->getDescription(), $violations)
        );
    }

    public function testUnreadableFileProducesNoViolations(): void
    {
        $rule = new ExcessiveLineLength();
        $report = new Report();

        @$rule->applyToFile('/nonexistent/phpmd-source.php', $report);

        static::assertCount(0, $report->getRuleViolations());
    }
}

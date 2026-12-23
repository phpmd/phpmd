<?php

trait ReadPrivateStaticField
{
    public function testIgnore(string $fieldname): bool
    {
        return !in_array($fieldname, self::$ignoreFields, true);
    }
}

final class testRuleDoesNotApplyToPrivateStaticFieldReadInTrait
{
    use ReadPrivateStaticField;

    private static $ignoreFields = ['one', 'two'];
    private $unused = 1;
}

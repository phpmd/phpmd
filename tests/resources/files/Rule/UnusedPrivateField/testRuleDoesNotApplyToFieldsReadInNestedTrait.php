<?php
trait InnerFieldReader
{
    public function values(): array
    {
        return [$this->value, "$this->text", static::$counter];
    }
}
trait OuterFieldReader
{
    use InnerFieldReader;
}
class testRuleDoesNotApplyToFieldsReadInNestedTrait
{
    use OuterFieldReader;
    private $value = 1;
    private $text = 'hello';
    private static $counter = 2;
    private $unused = 3;
}

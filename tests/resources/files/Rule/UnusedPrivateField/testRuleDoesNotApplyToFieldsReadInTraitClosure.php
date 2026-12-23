<?php
trait ClosureFieldReader
{
    public function values()
    {
        return function () {
            return [$this->value, "$this->text"];
        };
    }
}
class testRuleDoesNotApplyToFieldsReadInTraitClosure
{
    use ClosureFieldReader;
    private $value = 1;
    private $text = 'value';
}

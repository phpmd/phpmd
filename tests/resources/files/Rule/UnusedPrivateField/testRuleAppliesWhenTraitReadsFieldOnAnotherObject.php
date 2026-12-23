<?php
trait AnotherObjectFieldReader
{
    public function value($other)
    {
        return $other->value;
    }
}
class testRuleAppliesWhenTraitReadsFieldOnAnotherObject
{
    use AnotherObjectFieldReader;
    private $value = 1;
}

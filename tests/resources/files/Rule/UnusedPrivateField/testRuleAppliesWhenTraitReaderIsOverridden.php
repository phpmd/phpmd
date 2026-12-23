<?php
trait OverriddenFieldReader
{
    public function value()
    {
        return $this->value;
    }
}
class testRuleAppliesWhenTraitReaderIsOverridden
{
    use OverriddenFieldReader;
    private $value = 1;
    public function value()
    {
        return null;
    }
}

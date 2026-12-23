<?php
trait ParentFieldReader
{
    public function value()
    {
        return $this->value;
    }
}
class ParentWithPrivateField
{
    use ParentFieldReader;
    private $value = 1;
}
class testRuleAppliesWhenTraitReaderIsOnlyInherited extends ParentWithPrivateField
{
    private $value = 2;
}

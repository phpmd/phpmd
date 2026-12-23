<?php
trait FirstConflictingFieldReader
{
    public function value()
    {
        return $this->value;
    }
}
trait SecondConflictingFieldReader
{
    public function value()
    {
        return $this->value;
    }
}
class testRuleAppliesWhenClassOverridesConflictingTraitReaders
{
    use FirstConflictingFieldReader, SecondConflictingFieldReader;
    private $value = 1;
    public function value()
    {
        return null;
    }
}

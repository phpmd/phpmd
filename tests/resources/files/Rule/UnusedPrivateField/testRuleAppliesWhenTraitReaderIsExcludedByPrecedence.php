<?php
trait ExcludedFieldReader
{
    public function value()
    {
        return $this->value;
    }
}
trait PreferredNoFieldReader
{
    public function value()
    {
        return null;
    }
}
class testRuleAppliesWhenTraitReaderIsExcludedByPrecedence
{
    use ExcludedFieldReader, PreferredNoFieldReader {
        PreferredNoFieldReader::value insteadof ExcludedFieldReader;
    }
    private $value = 1;
}

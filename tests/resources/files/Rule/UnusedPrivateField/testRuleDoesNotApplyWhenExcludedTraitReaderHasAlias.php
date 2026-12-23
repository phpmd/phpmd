<?php
trait AliasedFieldReader
{
    public function value()
    {
        return $this->value;
    }
}
trait PreferredAliasNoFieldReader
{
    public function value()
    {
        return null;
    }
}
class testRuleDoesNotApplyWhenExcludedTraitReaderHasAlias
{
    use AliasedFieldReader, PreferredAliasNoFieldReader {
        PreferredAliasNoFieldReader::value insteadof AliasedFieldReader;
        AliasedFieldReader::value as readValue;
    }
    private $value = 1;
}

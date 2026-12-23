<?php
trait NestedClassFieldReader
{
    public function nested()
    {
        return new class {
            private $value = 1;
            private $text = 'nested';
            public function values()
            {
                return [$this->value, "$this->text"];
            }
        };
    }
}
class testRuleAppliesWhenTraitOnlyReadsNestedClassFields
{
    use NestedClassFieldReader;
    private $value = 2;
    private $text = 'outer';
}

<?php

/**
 * This file is part of PHP Mess Detector.
 *
 * Copyright (c) Manuel Pichler <mapi@phpmd.org>.
 * All rights reserved.
 *
 * Licensed under BSD License
 * For full copyright and license information, please see the LICENSE file.
 * Redistributions of files must retain the above copyright notice.
 *
 * @author Manuel Pichler <mapi@phpmd.org>
 * @copyright Manuel Pichler. All rights reserved.
 * @license https://opensource.org/licenses/bsd-license.php BSD License
 * @link http://phpmd.org/
 */

namespace PHPMD;

use ArrayAccess;
use PDepend\Input\ExcludePathFilter;
use PHPMD\Attribute\SuppressWarnings;
use PHPMD\Exception\RuleByNameNotFoundException;
use PHPMD\Exception\RuleClassFileNotFoundException;
use PHPMD\Exception\RuleClassNotFoundException;
use PHPMD\Exception\RuleNotFoundException;
use PHPMD\Exception\RuleSetNotFoundException;
use PHPMD\Exception\RuntimeException;
use PHPMD\Rule\Design\CouplingBetweenObjects;
use PHPMD\Rule\Design\ExcessiveClassComplexity;
use PHPMD\Rule\Design\ExcessiveClassLength;
use PHPMD\Rule\Design\TooManyMethods;
use PHPMD\RuleProperty\RulePropertySetter;
use SimpleXMLElement;
use Stringable;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * This factory class is used to create the {@link \PHPMD\RuleSet} instance
 * that PHPMD will use to analyze the source code.
 *
 * Handles XML/YAML/JSON/PHP config parsing, rule and property resolution,
 * and include-path management in one place; splitting it into per-format
 * parsers is tracked as future work rather than done piecemeal here.
 */
#[SuppressWarnings(ExcessiveClassLength::class)]
#[SuppressWarnings(ExcessiveClassComplexity::class)]
#[SuppressWarnings(CouplingBetweenObjects::class)]
#[SuppressWarnings(TooManyMethods::class)]
class RuleSetFactory
{
    /**
     * Is the strict mode active?
     *
     * @since 1.2.0
     */
    private bool $strict = false;

    /** The data directory set within the class constructor. */
    private readonly string $location;

    /** The minimum priority for rules to load. */
    private int $minimumPriority = Rule::LOWEST_PRIORITY;

    /** The maximum priority for rules to load. */
    private int $maximumPriority = Rule::HIGHEST_PRIORITY;

    /**
     * Constructs a new default rule-set factory instance.
     */
    public function __construct()
    {
        $this->location = __DIR__ . '/..';
    }

    /**
     * Activates the strict mode for all rule sets.
     *
     * @since 1.2.0
     */
    public function setStrict(): void
    {
        $this->strict = true;
    }

    /**
     * Sets the minimum priority that a rule must have.
     *
     * @param int $minimumPriority The minimum priority value.
     */
    public function setMinimumPriority(int $minimumPriority): void
    {
        $this->minimumPriority = $minimumPriority;
    }

    /**
     * Sets the maximum priority that a rule must have.
     *
     * @param int $maximumPriority The maximum priority value.
     */
    public function setMaximumPriority(int $maximumPriority): void
    {
        $this->maximumPriority = $maximumPriority;
    }

    /**
     * Creates an array of rule-set instances for the given argument.
     *
     * @param list<string> $ruleSetFileNames Rule-set filenames or identifier.
     * @return list<RuleSet>
     * @throws RuntimeException
     * @throws ParseException
     */
    public function createRuleSets(array $ruleSetFileNames): array
    {
        $ruleSets = [];

        foreach ($ruleSetFileNames as $ruleSetFileName) {
            $ruleSets[] = $this->createSingleRuleSet($ruleSetFileName);
        }

        return $ruleSets;
    }

    /**
     * Creates a single rule-set instance for the given filename or identifier.
     *
     * @param string $ruleSetOrFileName The rule-set filename or identifier.
     * @throws RuleSetNotFoundException
     * @throws RuntimeException
     * @throws ParseException
     */
    public function createSingleRuleSet(string $ruleSetOrFileName): RuleSet
    {
        $fileName = $this->createRuleSetFileName($ruleSetOrFileName);

        return $this->parseRuleSetNode($fileName);
    }

    /**
     * Lists available rule-set identifiers.
     *
     * @return list<string>
     */
    public function listAvailableRuleSets(): array
    {
        $bundledDirectory = $this->location . '/rulesets/';
        $workingDirectory = getcwd() . '/rulesets/';

        $ruleSets = self::listRuleSetsInDirectory($bundledDirectory);
        if (realpath($workingDirectory) !== realpath($bundledDirectory)) {
            $ruleSets = array_values(
                array_unique([
                    ...$ruleSets,
                    ...self::listRuleSetsInDirectory($workingDirectory),
                ])
            );
        }

        return $ruleSets;
    }

    /**
     * This method creates the filename for a rule-set identifier, or it returns
     * the input when it is already a filename.
     *
     * @param string $ruleSetOrFileName The rule-set filename or identifier.
     * @return string Path to rule set file name
     * @throws RuleSetNotFoundException Thrown if no readable file found
     */
    private function createRuleSetFileName(string $ruleSetOrFileName): string
    {
        foreach ($this->filePaths($ruleSetOrFileName) as $filePath) {
            if ($this->isReadableFile($filePath)) {
                return $filePath;
            }
        }

        throw new RuleSetNotFoundException($ruleSetOrFileName);
    }

    /**
     * Lists available rule-set identifiers in given directory.
     *
     * @param string $directory The directory to scan for rule-sets.
     * @return list<string>
     */
    private static function listRuleSetsInDirectory(string $directory): array
    {
        $ruleSets = [];
        if (is_dir($directory)) {
            $filesPaths = scandir($directory) ?: [];
            foreach ($filesPaths as $file) {
                $matches = [];
                if (is_file($directory . $file) && preg_match('/^(.*)\.xml$/', $file, $matches)) {
                    $ruleSets[] = $matches[1];
                }
            }
        }

        return $ruleSets;
    }

    /**
     * This method parses the rule-set definition in the given file.
     *
     * @throws RuntimeException When loading the XML file fails.
     * @throws ParseException When parsing the YAML file fails.
     */
    private function parseRuleSetNode(string $fileName): RuleSet
    {
        $format = preg_match('/\.(?<format>php|json|ya?ml)(?:\.dist)?$/i', $fileName, $match)
            ? strtolower($match['format'])
            : 'xml';

        return match ($format) {
            'php' => $this->getConfigFromPhpFile($fileName),
            'yml', 'yaml' => $this->getConfigFromYamlFile($fileName),
            'json' => $this->getConfigFromJsonFile($fileName),
            default => $this->getConfigFromXmlFile($fileName),
        };
    }

    /**
     * This method parses a single rule xml node. Bases on the structure of the
     * xml node this method delegates the parsing process to another method in
     * this class.
     *
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $node
     * @throws RuleClassNotFoundException
     * @throws RuntimeException
     * @throws ParseException
     */
    private function parseRuleNode(RuleSet $ruleSet, array|ArrayAccess|SimpleXMLElement $node): void
    {
        $ref = $node['ref'] ?? '';
        if ((!$ref instanceof Stringable) && !is_string($ref)) {
            throw new RuntimeException('Invalid ref');
        }

        if ($ref === '') {
            $this->parseSingleRuleNode($ruleSet, $node);

            return;
        }

        if (preg_match('/\.(?:xml|ya?ml|php)$/i', $ref)) {
            $this->parseRuleSetReferenceNode($ruleSet, $node);

            return;
        }

        $this->parseRuleReferenceNode($ruleSet, $node, $ref);
    }

    /**
     * This method parses a complete rule set that was includes a reference in
     * the currently parsed ruleset.
     *
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleSetNode
     * @throws RuntimeException
     * @throws ParseException
     */
    private function parseRuleSetReferenceNode(
        RuleSet $ruleSet,
        array|ArrayAccess|SimpleXMLElement $ruleSetNode,
    ): void {
        $reference = $this->parseRuleSetReference($ruleSetNode);
        $filters = $this->parseRuleExclusions($ruleSetNode);
        foreach ($reference as $rule) {
            if ($this->isIncluded($rule, $ruleSetNode)) {
                $ruleSet->addRule($rule);
                $ruleSet->addRuleExclusions($rule, [...$reference->getRuleExclusions($rule), ...$filters]);
            }
        }
    }

    /**
     * Parses a rule-set xml file referenced by the given rule-set xml element.
     *
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleSetNode
     * @throws RuntimeException
     * @throws ParseException
     * @since 0.2.3
     */
    private function parseRuleSetReference(array|ArrayAccess|SimpleXMLElement $ruleSetNode): RuleSet
    {
        $ruleSetFactory = new self();
        $ruleSetFactory->setMinimumPriority($this->minimumPriority);
        $ruleSetFactory->setMaximumPriority($this->maximumPriority);

        $ref = $ruleSetNode['ref'] ?? '';
        if ((!$ref instanceof Stringable) && !is_string($ref)) {
            throw new RuntimeException('Invalid ref');
        }

        return $ruleSetFactory->createSingleRuleSet((string) $ref);
    }

    /**
     * Checks if the given rule is included/not excluded by the given rule-set
     * reference node.
     *
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleSetNode
     * @throws RuntimeException
     * @since 0.2.3
     */
    private function isIncluded(Rule $rule, array|ArrayAccess|SimpleXMLElement $ruleSetNode): bool
    {
        $excludes = $ruleSetNode instanceof SimpleXMLElement ? ($ruleSetNode->exclude ?? []) : null;
        $excludes ??= $ruleSetNode['exclude'] ?? [];

        if (!is_iterable($excludes)) {
            throw new RuntimeException('Invalid exclude');
        }

        foreach ($excludes as $exclude) {
            if (!is_string($exclude)) {
                if ($exclude instanceof SimpleXMLElement) {
                    $exclude = $exclude['name'] ?? '';
                    $exclude = (string) $exclude;
                }
            }
            if (!is_string($exclude)) {
                throw new RuntimeException('Invalid ref');
            }

            if ($rule->getName() === $exclude) {
                return false;
            }
        }

        return true;
    }

    /**
     * This method will create a single rule instance and add it to the given
     * {@link \PHPMD\RuleSet} object.
     *
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     * @throws RuleClassFileNotFoundException
     * @throws RuleClassNotFoundException
     * @throws RuntimeException
     */
    private function parseSingleRuleNode(RuleSet $ruleSet, array|ArrayAccess|SimpleXMLElement $ruleNode): void
    {
        $className = $this->resolveRuleClassNameAttribute($ruleNode);

        if ($className === '' && !isset($ruleNode['file'])) {
            $this->modifyExistingRuleset($ruleSet, $ruleNode);

            return;
        }

        $fileName = $this->resolveRuleFileName($ruleNode, $ruleSet);

        if ($className === '') {
            $className = $ruleNode['class'] ?? ($fileName === '' ? '' : pathinfo($fileName, PATHINFO_FILENAME));
        }
        if ((!$className instanceof Stringable) && !is_string($className)) {
            throw new RuntimeException('Invalid class');
        }

        /** @var class-string<Rule> */
        $className = (string) $className;

        $fileName = $this->resolveRuleClassFileName($className, $fileName);
        $this->ensureRuleClassLoaded($className, $fileName);

        $rule = $this->createConfiguredRule($className, $ruleSet, $ruleNode);

        if ($rule->getPriority() <= $this->minimumPriority && $rule->getPriority() >= $this->maximumPriority) {
            $ruleSet->addRule($rule);
            $ruleSet->addRuleExclusions($rule, $this->parseRuleExclusions($ruleNode));
        }
    }

    /**
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     */
    private function resolveRuleClassNameAttribute(array|ArrayAccess|SimpleXMLElement $ruleNode): string
    {
        if (!isset($ruleNode['class'])) {
            return '';
        }

        $value = $ruleNode['class'];

        return is_string($value) || $value instanceof Stringable ? (string) $value : '';
    }

    /**
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     * @throws RuntimeException
     */
    private function resolveRuleFileName(array|ArrayAccess|SimpleXMLElement $ruleNode, RuleSet $ruleSet): string
    {
        if (!isset($ruleNode['file'])) {
            return '';
        }

        if ((!$ruleNode['file'] instanceof Stringable) && !is_string($ruleNode['file'])) {
            throw new RuntimeException('Invalid file');
        }
        $ruleNodeFile = (string) $ruleNode['file'];

        if (is_readable($ruleNodeFile)) {
            return $ruleNodeFile;
        }

        $ruleSetFolderPath = dirname($ruleSet->getFileName());
        if (is_readable($ruleSetFolderPath . DIRECTORY_SEPARATOR . $ruleNodeFile)) {
            return $ruleSetFolderPath . DIRECTORY_SEPARATOR . $ruleNodeFile;
        }

        return '';
    }

    private function resolveRuleClassFileName(string $className, string $fileName): string
    {
        if (!is_readable($fileName)) {
            $fileName = strtr($className, '\\', '/') . '.php';
        }

        if (!is_readable($fileName)) {
            $fileName = str_replace(['\\', '_'], '/', $className) . '.php';
        }

        return $fileName;
    }

    /**
     * @param class-string<Rule> $className
     * @throws RuleClassFileNotFoundException
     * @throws RuleClassNotFoundException
     */
    private function ensureRuleClassLoaded(string $className, string $fileName): void
    {
        if (class_exists($className)) {
            return;
        }

        if (!stream_resolve_include_path($fileName)) {
            throw new RuleClassFileNotFoundException($className);
        }

        include_once $fileName;

        if (!class_exists($className)) {
            throw new RuleClassNotFoundException($className);
        }
    }

    /**
     * @param class-string<Rule> $className
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     * @throws RuntimeException
     */
    private function createConfiguredRule(
        string $className,
        RuleSet $ruleSet,
        array|ArrayAccess|SimpleXMLElement $ruleNode,
    ): Rule {
        $rule = new $className();
        $this->withNonEmptyStringAtKey($ruleNode, 'name', $rule->setName(...));
        $this->withNonEmptyStringAtKey($ruleNode, 'message', $rule->setMessage(...));
        $this->withNonEmptyStringAtKey($ruleNode, 'externalInfoUrl', $rule->setExternalInfoUrl(...));

        $rule->setRuleSetName($ruleSet->getName());

        $this->withNonEmptyStringAtKey($ruleNode, 'since', [$rule, 'setSince']);

        $this->parseRuleProperties($rule, $ruleNode);

        return $rule;
    }

    /**
     * This method parses a single rule that was included from a different
     * rule-set.
     *
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     * @throws RuleSetNotFoundException
     * @throws RuleByNameNotFoundException
     * @throws RuntimeException
     * @throws ParseException
     */
    private function parseRuleReferenceNode(
        RuleSet $ruleSet,
        array|ArrayAccess|SimpleXMLElement $ruleNode,
        string $ref,
    ): void {
        [
            'file' => $fileName,
            'rule' => $ruleName,
        ] = preg_match('`^(?<file>.*\.(?:xml|ya?ml|php))/(?<rule>.*)`i', $ref, $matches)
            ? $matches
            : ['file' => '', 'rule' => $ref];

        $ruleSetRef = $fileName === ''
            ? $this->findFileForRule($ruleName)
            : $this->createSingleRuleSet($this->createRuleSetFileName($fileName));

        $rule = $ruleSetRef->getRuleByName($ruleName);

        $this->withNonEmptyStringAtKey($ruleNode, 'name', $rule->setName(...));
        $this->withNonEmptyStringAtKey($ruleNode, 'message', $rule->setMessage(...));
        $this->withNonEmptyStringAtKey($ruleNode, 'externalInfoUrl', $rule->setExternalInfoUrl(...));

        $this->parseRuleProperties($rule, $ruleNode);

        if ($rule->getPriority() <= $this->minimumPriority && $rule->getPriority() >= $this->maximumPriority) {
            $ruleSet->addRule($rule);
            $ruleSet->addRuleExclusions($rule, [
                ...$ruleSetRef->getRuleExclusions($rule),
                ...$this->parseRuleExclusions($ruleNode),
            ]);
        }
    }

    /**
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $config
     * @throws RuntimeException
     */
    private function withNonEmptyStringAtKey(
        array|ArrayAccess|SimpleXMLElement $config,
        string $key,
        callable $setter,
    ): void {
        $value = $config[$key] ?? '';

        if ($value instanceof SimpleXMLElement) {
            $value = (string) $value;
        }

        if ((!$value instanceof Stringable) && !is_string($value)) {
            throw new RuntimeException('Invalid priority');
        }
        $value = trim($value);

        if ($value !== '') {
            $setter($value);
        }
    }

    /**
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     * @throws RuntimeException
     */
    private function parseRuleProperties(Rule $rule, array|ArrayAccess|SimpleXMLElement $ruleNode): void
    {
        $this->withNonEmptyStringAtKey($ruleNode, 'description', [$rule, 'setDescription']);
        $this->withNonEmptyStringAtKey($ruleNode, 'example', [$rule, 'addExample']);

        $this->applyPriorityAttribute($rule, $ruleNode);
        $this->applyPropertiesAttribute($rule, $ruleNode);

        if ($ruleNode instanceof SimpleXMLElement) {
            $this->applyXmlChildNodes($rule, $ruleNode);
        }
    }

    /**
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     * @throws RuntimeException
     */
    private function applyPriorityAttribute(Rule $rule, array|ArrayAccess|SimpleXMLElement $ruleNode): void
    {
        if (!isset($ruleNode['priority'])) {
            return;
        }

        $priority = $ruleNode['priority'];
        if (!is_int($priority) && (!is_string($priority) || !ctype_digit($priority))) {
            throw new RuntimeException('Invalid priority');
        }
        $rule->setPriority((int) $priority);
    }

    /**
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     * @throws RuntimeException
     */
    private function applyPropertiesAttribute(Rule $rule, array|ArrayAccess|SimpleXMLElement $ruleNode): void
    {
        if (!isset($ruleNode['properties'])) {
            return;
        }

        $properties = $ruleNode['properties'];
        if (!is_iterable($properties)) {
            throw new RuntimeException('Invalid properties');
        }
        $this->parsePropertiesNode($rule, $properties);
    }

    /**
     * @throws RuntimeException
     */
    private function applyXmlChildNodes(Rule $rule, SimpleXMLElement $ruleNode): void
    {
        foreach ($ruleNode->children() as $node) {
            if ($node->getName() === 'description') {
                $rule->setDescription((string) $node);
            } elseif ($node->getName() === 'example') {
                $rule->addExample((string) $node);
            } elseif ($node->getName() === 'priority') {
                $rule->setPriority((int) $node);
            } elseif ($node->getName() === 'properties') {
                $this->parsePropertiesNode($rule, $node);
            }
        }
    }

    /**
     * Modify an existing rule in the ruleset by name.
     *
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     * @throws RuntimeException
     */
    private function modifyExistingRuleset(RuleSet $ruleSet, array|ArrayAccess|SimpleXMLElement $ruleNode): void
    {
        $name = $ruleNode['name'] ?? null;
        $ruleName = is_string($name) || $name instanceof Stringable ? (string) $name : '';

        try {
            $rule = $ruleSet->getRuleByName($ruleName);
            $this->parseRuleProperties($rule, $ruleNode);
            $ruleSet->addRuleExclusions($rule, $this->parseRuleExclusions($ruleNode));
        } catch (RuleByNameNotFoundException) {
            return;
        }
    }

    /**
     * @param array<mixed>|ArrayAccess<string, mixed>|SimpleXMLElement $ruleNode
     * @return list<ExcludePathFilter>
     * @throws RuntimeException
     */
    private function parseRuleExclusions(array|ArrayAccess|SimpleXMLElement $ruleNode): array
    {
        $values = $ruleNode instanceof SimpleXMLElement
            ? ($ruleNode->{'exclude-pattern'} ?? [])
            : ($ruleNode['exclude-pattern'] ?? []);

        if (!is_iterable($values)) {
            throw new RuntimeException('Invalid rule exclude-pattern must be a list');
        }

        $patterns = [];
        foreach ($values as $value) {
            if ($value instanceof SimpleXMLElement) {
                $value = (string) $value;
            }
            if (!is_string($value)) {
                throw new RuntimeException('Invalid rule exclude-pattern entry');
            }
            $pattern = trim($value);
            if ($pattern !== '') {
                $patterns[] = $pattern;
            }
        }

        return $patterns === [] ? [] : [new ExcludePathFilter($patterns)];
    }

    /**
     * This method parses a xml properties structure and adds all found properties
     * to the given <b>$rule</b> object.
     *
     * <code>
     *   ...
     *   <properties>
     *       <property name="foo" value="42" />
     *       <property name="bar" value="23" />
     *       ...
     *   </properties>
     *   ...
     * </code>
     *
     * @param iterable<mixed> $propertiesNode
     * @throws RuntimeException
     */
    private function parsePropertiesNode(Rule $rule, iterable $propertiesNode): void
    {
        if ($propertiesNode instanceof SimpleXMLElement) {
            foreach ($propertiesNode->children() as $node) {
                if ($node->getName() === 'property') {
                    $this->addProperty($rule, $node);
                }
            }

            return;
        }

        foreach ($propertiesNode as $name => $value) {
            if (!is_string($name)) {
                throw new RuntimeException('Invalid name');
            }
            if (!is_scalar($value)) {
                throw new RuntimeException('Invalid value');
            }

            $name = trim($name);
            if ($name !== '') {
                $rule->addProperty($name, (string) $value);
            }
        }

        RulePropertySetter::setDefaultValues($rule);
    }

    /**
     * Adds an additional property to the given <b>$rule</b> instance.
     */
    private function addProperty(Rule $rule, SimpleXMLElement $node): void
    {
        $name = trim((string) $node['name']);
        $value = trim($this->getPropertyValue($node));
        if ($name !== '' && $value !== '') {
            $rule->addProperty($name, $value);
        }
    }

    /**
     * Returns the value of a property node. This value can be expressed in
     * two different notations. First version is an attribute named <b>value</b>
     * and the second valid notation is a child element named <b>value</b> that
     * contains the value as character data.
     *
     * @since 0.2.5
     */
    private function getPropertyValue(SimpleXMLElement $propertyNode): string
    {
        if (isset($propertyNode->value)) {
            return (string) $propertyNode->value;
        }

        return (string) $propertyNode['value'];
    }

    /**
     * Returns an array of path exclude patterns in format described at
     *
     * http://pmd.sourceforge.net/pmd-5.0.4/howtomakearuleset.html#Excluding_files_from_a_ruleset
     *
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @return list<string>
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getExcludePatterns(array $fileNames): array
    {
        return $this->getArrayPropertyFromFile($fileNames, 'exclude-pattern');
    }

    /**
     * Returns an array of paths
     *
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @return list<string>
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getPaths(array $fileNames): array
    {
        return $this->getArrayPropertyFromFile($fileNames, 'paths');
    }

    /**
     * Returns an array of suffixes
     *
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @return list<string>
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getSuffixes(array $fileNames): array
    {
        return $this->getArrayPropertyFromFile($fileNames, 'suffixes');
    }

    /**
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getFormat(array $fileNames): ?string
    {
        $value = $this->getPropertyFromFile($fileNames, 'format');
        if (!is_string($value) && $value !== null) {
            throw new RuntimeException('Invalid format must be a string');
        }

        return $value;
    }

    /**
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getCacheFile(array $fileNames): ?string
    {
        $value = $this->getPropertyFromFile($fileNames, 'cache-file');
        if (!is_string($value) && $value !== null) {
            throw new RuntimeException('Invalid cache-file must be a string');
        }

        return $value;
    }

    /**
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getCacheStrategy(array $fileNames): ?string
    {
        $value = $this->getPropertyFromFile($fileNames, 'cache-strategy');
        if (!is_string($value) && $value !== null) {
            throw new RuntimeException('Invalid cache-strategy must be a string');
        }

        return $value;
    }

    /**
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getBaseLineFile(array $fileNames): ?string
    {
        $value = $this->getPropertyFromFile($fileNames, 'baseline-file');
        if (!is_string($value) && $value !== null) {
            throw new RuntimeException('Invalid baseline-file must be a string');
        }

        return $value;
    }

    /**
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getBoostrap(array $fileNames): ?string
    {
        $value = $this->getPropertyFromFile($fileNames, 'bootstrap');
        if (!is_string($value) && $value !== null) {
            throw new RuntimeException('Invalid bootstrap must be a string');
        }

        return $value;
    }

    /**
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getMinimumPriority(array $fileNames): ?int
    {
        $value = $this->getPropertyFromFile($fileNames, 'minimum-priority');
        if ($value === null) {
            return null;
        }
        if (!is_int($value) && !ctype_digit($value)) {
            throw new RuntimeException('Invalid minimum-priority must be a integer');
        }

        return (int) $value;
    }

    /**
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getMaximumPriority(array $fileNames): ?int
    {
        $value = $this->getPropertyFromFile($fileNames, 'maximum-priority');
        if ($value === null) {
            return null;
        }
        if (!is_int($value) && !ctype_digit($value)) {
            throw new RuntimeException('Invalid maximum-priority must be a integer');
        }

        return (int) $value;
    }

    /**
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function getThreads(array $fileNames): ?int
    {
        $value = $this->getPropertyFromFile($fileNames, 'threads');
        if ($value === null) {
            return null;
        }
        if (!is_int($value) && !ctype_digit($value)) {
            throw new RuntimeException('Invalid threads must be a integer');
        }

        return (int) $value;
    }

    /**
     * @param list<string> $fileNames The filename of a rule-set definition.
     * @throws RuntimeException Thrown if file is not proper xml
     * @throws ParseException
     * @internal
     */
    public function isCacheEnabled(array $fileNames): bool
    {
        $value = $this->getPropertyFromFile($fileNames, 'cache') ?? false;
        if (is_string($value)) {
            $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }
        if (!is_bool($value)) {
            throw new RuntimeException('Invalid cache must be a boolean');
        }

        return $value;
    }

    /**
     * Extract array property from a single ruleset file.
     *
     * @param list<string> $fileNames
     * @return list<string>
     * @throws RuntimeException
     * @throws ParseException
     */
    private function getArrayPropertyFromFile(array $fileNames, string $property): array
    {
        $result = [];
        $files = array_map(trim(...), $fileNames);
        $files = array_filter($files);

        foreach ($files as $ruleSetFileName) {
            $ruleSetFileName = $this->createRuleSetFileName($ruleSetFileName);

            $format = preg_match('/\.(?<format>php|json|ya?ml)(?:\.dist)?$/i', $ruleSetFileName, $match)
                ? strtolower($match['format'])
                : 'xml';

            if ($format !== 'xml') {
                $values = $this->getArrayPropertyFromArrayConfig($ruleSetFileName, $format, $property);
                $result = [...$result, ...$values];

                continue;
            }

            $values = $this->getArrayPropertyFromXmlConfig($ruleSetFileName, $property);
            $result = [...$result, ...$values];
        }

        return $result;
    }

    /**
     * Extract array property from an array-based config file (php, yml, yaml, json).
     *
     * @return list<string>
     * @throws RuntimeException
     * @throws ParseException
     */
    private function getArrayPropertyFromArrayConfig(string $fileName, string $format, string $property): array
    {
        $config = match ($format) {
            'php' => include $fileName,
            'yml', 'yaml' => Yaml::parseFile($fileName),
            'json' => json_decode(file_get_contents($fileName) ?: '', true),
            default => throw new RuntimeException('Unsupported format: ' . $format),
        };

        if (!is_array($config)) {
            throw new RuntimeException('Invalid config');
        }

        $patterns = $config[$property] ?? [];
        if (!is_array($patterns)) {
            throw new RuntimeException("Invalid {$property} must be an array");
        }

        $values = [];
        foreach ($patterns as $pattern) {
            if (!is_string($pattern)) {
                throw new RuntimeException("Invalid {$property} entry");
            }
            $values[] = $pattern;
        }

        return $values;
    }

    /**
     * Extract array property from an xml-based config file.
     *
     * @return list<string>
     * @throws RuntimeException
     */
    private function getArrayPropertyFromXmlConfig(string $fileName, string $property): array
    {
        // Hide error messages
        $libxml = libxml_use_internal_errors(true);
        $fileContent = file_get_contents($fileName);
        if ($fileContent === false) {
            throw new RuntimeException('Unable to load ' . $fileName);
        }

        $xml = simplexml_load_string($fileContent);
        if (!$xml) {
            // Reset error handling to previous setting
            libxml_use_internal_errors($libxml);
            $error = libxml_get_last_error();

            throw new RuntimeException($error ? trim($error->message) : 'Unknown error');
        }

        $values = [];
        foreach ($xml->children() as $node) {
            if ($node->getName() === $property) {
                $values[] = '' . $node;
            }
        }

        return $values;
    }

    /**
     * @param list<string> $fileNames
     * @throws RuntimeException
     * @throws ParseException
     */
    private function getPropertyFromFile(array $fileNames, string $property): mixed
    {
        $files = array_map(trim(...), $fileNames);
        $files = array_filter($files);

        foreach ($files as $ruleSetFileName) {
            $ruleSetFileName = $this->createRuleSetFileName($ruleSetFileName);

            $format = preg_match('/\.(?<format>php|json|ya?ml)(?:\.dist)?$/i', $ruleSetFileName, $match)
                ? strtolower($match['format'])
                : 'xml';

            if ($format !== 'xml') {
                $value = $this->getPropertyFromArrayConfig($ruleSetFileName, $format, $property);
                if ($value !== null) {
                    return $value;
                }

                continue;
            }

            $value = $this->getPropertyFromXmlConfig($ruleSetFileName, $property);
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @throws RuntimeException
     * @throws ParseException
     */
    private function getPropertyFromArrayConfig(string $fileName, string $format, string $property): mixed
    {
        $config = match ($format) {
            'php' => include $fileName,
            'yml', 'yaml' => Yaml::parseFile($fileName),
            'json' => json_decode(file_get_contents($fileName) ?: '', true),
            default => throw new RuntimeException('Unsupported format: ' . $format),
        };

        if (!is_array($config)) {
            throw new RuntimeException('Invalid config');
        }

        return $config[$property] ?? null;
    }

    /**
     * @throws RuntimeException
     */
    private function getPropertyFromXmlConfig(string $fileName, string $property): ?string
    {
        // Hide error messages
        $libxml = libxml_use_internal_errors(true);
        $fileContent = file_get_contents($fileName);
        if ($fileContent === false) {
            throw new RuntimeException('Unable to load ' . $fileName);
        }

        $xml = simplexml_load_string($fileContent);
        if (!$xml) {
            // Reset error handling to previous setting
            libxml_use_internal_errors($libxml);
            $error = libxml_get_last_error();

            throw new RuntimeException($error ? trim($error->message) : 'Unknown error');
        }

        foreach ($xml->children() as $node) {
            if ($node->getName() === $property) {
                return '' . $node;
            }
        }

        return null;
    }

    /**
     * Checks if given file path exists, is file (or symlink to file)
     * and is readable by current user
     *
     * @param string $filePath File path to check against
     * @return bool True if file exists and is readable, false otherwise
     */
    private function isReadableFile(string $filePath): bool
    {
        return is_readable($filePath) && is_file($filePath);
    }

    /**
     * Returns list of possible file paths to search against code rules
     *
     * @param string $fileName Rule set file name
     * @return list<string> Array of possible file locations
     */
    private function filePaths(string $fileName): array
    {
        $filePathParts = [
            [$fileName],
            [$this->location, $fileName],
            [$this->location, 'rulesets', $fileName . '.xml'],
            [getcwd(), 'rulesets', $fileName . '.xml'],
        ];

        foreach (explode(PATH_SEPARATOR, get_include_path()) as $includePath) {
            $filePathParts[] = [$includePath, $fileName];
            $filePathParts[] = [$includePath, $fileName . '.xml'];
        }

        return array_map('implode', array_fill(0, \count($filePathParts), DIRECTORY_SEPARATOR), $filePathParts);
    }

    /**
     * Load rule-set config from a .php file.
     *
     * @throws RuntimeException
     * @throws ParseException
     */
    private function getConfigFromPhpFile(string $fileName): RuleSet
    {
        $config = include $fileName;
        if (!is_array($config)) {
            throw new RuntimeException('Invalid config');
        }

        return $this->getConfigFromArray($fileName, $config);
    }

    /**
     * Load rule-set config from a .yaml file.
     *
     * @throws ParseException
     * @throws RuntimeException
     */
    private function getConfigFromYamlFile(string $fileName): RuleSet
    {
        $config = Yaml::parseFile($fileName);
        if (!is_array($config)) {
            throw new RuntimeException('Invalid config');
        }

        return $this->getConfigFromArray($fileName, $config);
    }

    /**
     * Load rule-set config from a .json file.
     *
     * @throws RuntimeException
     * @throws ParseException
     */
    private function getConfigFromJsonFile(string $fileName): RuleSet
    {
        $config = json_decode(file_get_contents($fileName) ?: '', true);
        if (!is_array($config)) {
            throw new RuntimeException('Invalid config');
        }

        return $this->getConfigFromArray($fileName, $config);
    }

    /**
     * Load rule-set config from filename and array.
     *
     * @param array<mixed> $config
     * @throws RuntimeException
     * @throws ParseException
     */
    private function getConfigFromArray(string $fileName, array $config): RuleSet
    {
        $name = $config['name'] ?? null;
        if (!is_string($name) && $name !== null) {
            throw new RuntimeException('Invalid name');
        }
        $ruleSet = $this->initRuleSet($fileName, $name);
        $this->configRuleSetWith($ruleSet, $config);

        return $ruleSet;
    }

    /**
     * Load rule-set config from a .xml file.
     *
     * @throws RuntimeException
     * @throws ParseException
     */
    private function getConfigFromXmlFile(string $fileName): RuleSet
    {
        $xml = $this->loadXmlFile($fileName);

        $name = isset($xml['name']) ? (string) $xml['name'] : null;
        $ruleSet = $this->initRuleSet($fileName, $name);

        $this->applyXmlIncludePaths($fileName, $xml);
        $this->applyXmlRuleSetChildren($ruleSet, $xml);

        return $ruleSet;
    }

    /**
     * @throws RuntimeException
     */
    private function loadXmlFile(string $fileName): SimpleXMLElement
    {
        // Hide error messages
        $libxml = libxml_use_internal_errors(true);

        $fileContent = file_get_contents($fileName);
        $xml = $fileContent ? simplexml_load_string($fileContent) : false;
        if ($xml === false) {
            // Reset error handling to previous setting
            libxml_use_internal_errors($libxml);

            $error = libxml_get_last_error() ?: null;

            throw new RuntimeException(trim($error?->message ?: ''));
        }

        return $xml;
    }

    private function applyXmlIncludePaths(string $fileName, SimpleXMLElement $xml): void
    {
        foreach ($xml->children() as $node) {
            if ($node->getName() === 'php-includepath') {
                $this->addIncludePath($fileName, (string) $node);
            }
        }
    }

    /**
     * @throws RuntimeException
     * @throws ParseException
     */
    private function applyXmlRuleSetChildren(RuleSet $ruleSet, SimpleXMLElement $xml): void
    {
        foreach ($xml->children() as $node) {
            if ($node->getName() === 'description') {
                $ruleSet->setDescription((string) $node);
            } elseif ($node->getName() === 'rule') {
                $this->parseRuleNode($ruleSet, $node);
            }
        }
    }

    /**
     * Configure RuleSet according to given array config.
     *
     * @param array<mixed> $config
     * @throws RuntimeException
     * @throws ParseException
     */
    private function configRuleSetWith(RuleSet $ruleSet, array $config): void
    {
        $description = $config['description'] ?? '';
        if (!is_string($description)) {
            throw new RuntimeException('Invalid description');
        }
        $ruleSet->setDescription($description);

        foreach ((array) ($config['php-includepath'] ?? []) as $value) {
            if (!is_string($value)) {
                throw new RuntimeException('Invalid php-includepath');
            }
            $this->addIncludePath($ruleSet->getFileName(), $value);
        }

        foreach ((array) ($config['rules'] ?? []) as $rule) {
            if (!is_array($rule) && (!$rule instanceof ArrayAccess)) {
                throw new RuntimeException('Invalid rules');
            }
            $this->parseRuleNode($ruleSet, $rule);
        }
    }

    /**
     * Create a RuleSet with initial properties: filename, name (inferred from filename if null)
     * and propagate the RuleSetFactory strict state into this new RuleSet.
     */
    private function initRuleSet(string $fileName, ?string $name): RuleSet
    {
        $ruleSet = new RuleSet();
        $ruleSet->setFileName($fileName);
        $ruleSet->setName($name ?? pathinfo($fileName, PATHINFO_FILENAME));

        if ($this->strict) {
            $ruleSet->setStrict();
        }

        return $ruleSet;
    }

    /**
     * Add given path to PHP include paths.
     */
    private function addIncludePath(string $fileName, string $includePath): void
    {
        $directory = dirname($fileName) . DIRECTORY_SEPARATOR . $includePath;

        if (is_dir($directory)) {
            $includePath = realpath($directory);
        }

        set_include_path(get_include_path() . PATH_SEPARATOR . $includePath);
    }

    /**
     * Return the first file in the internal ruleset having a given rule name.
     *
     * @throws RuleNotFoundException
     * @throws RuleSetNotFoundException
     * @throws RuntimeException
     * @throws ParseException
     */
    private function findFileForRule(string $ruleName): RuleSet
    {
        foreach (InternalRuleSet::getNames() as $setName) {
            $ruleSet = $this->createSingleRuleSet($this->createRuleSetFileName($setName));

            foreach ($ruleSet->getRules() as $rule) {
                if ($rule->getName() === $ruleName) {
                    return $ruleSet;
                }
            }
        }

        throw new RuleNotFoundException($ruleName);
    }
}

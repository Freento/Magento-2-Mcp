<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\EntityTool\Product;

use Freento\Mcp\Model\Config;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Eav\Model\Entity\Attribute\Source\Boolean as BooleanSource;
use Magento\Eav\Model\Entity\Attribute\Source\Table as TableSource;
use Magento\Framework\App\ResourceConnection;
use Psr\Log\LoggerInterface;

/**
 * Product EAV attributes available to MCP tools and their option values
 */
class AttributeProvider
{
    public const BACKEND_TYPE_STATIC = 'static';
    public const FRONTEND_INPUT_MULTISELECT = 'multiselect';
    public const FRONTEND_INPUT_BOOLEAN = 'boolean';
    private const EXCLUDED_FRONTEND_INPUTS = ['gallery'];
    private const OPTION_TABLE = 'eav_attribute_option';

    /** @var array<string, Attribute>|null Attributes available to MCP tools */
    private ?array $availableAttributes = null;

    /** @var array<string, Attribute>|null Available attributes not excluded in configuration */
    private ?array $attributes = null;

    /** @var string[]|null Attribute codes excluded in configuration */
    private ?array $configExcludedCodes = null;

    /** @var array<string, array<string, string>> Option maps keyed by "attribute_code:store_id" */
    private array $options = [];

    /**
     * @param AttributeCollectionFactory $attributeCollectionFactory
     * @param Config $config
     * @param BooleanSource $booleanSource
     * @param ResourceConnection $resourceConnection
     * @param LoggerInterface $logger
     * @param string[] $excludedAttributes Attribute codes not available to MCP tools
     */
    public function __construct(
        private readonly AttributeCollectionFactory $attributeCollectionFactory,
        private readonly Config $config,
        private readonly BooleanSource $booleanSource,
        private readonly ResourceConnection $resourceConnection,
        private readonly LoggerInterface $logger,
        private readonly array $excludedAttributes = []
    ) {
    }

    /**
     * Get product attributes available to MCP tools, without configuration exclusions applied
     *
     * @return array<string, Attribute>
     */
    public function getAvailableAttributes(): array
    {
        if ($this->availableAttributes === null) {
            $this->availableAttributes = [];

            $collection = $this->attributeCollectionFactory->create();
            $collection->addFieldToFilter('backend_type', ['neq' => self::BACKEND_TYPE_STATIC]);
            $collection->addFieldToFilter('frontend_input', [
                ['nin' => self::EXCLUDED_FRONTEND_INPUTS],
                ['null' => true],
            ]);
            if ($this->excludedAttributes) {
                $collection->addFieldToFilter('attribute_code', ['nin' => array_values($this->excludedAttributes)]);
            }

            $collection->setOrder('attribute_code', 'ASC');

            /** @var Attribute $attribute */
            foreach ($collection as $attribute) {
                $this->availableAttributes[$attribute->getAttributeCode()] = $attribute;
            }
        }

        return $this->availableAttributes;
    }

    /**
     * Get supported product attributes keyed by attribute code
     *
     * @return array<string, Attribute>
     */
    public function getAttributes(): array
    {
        if ($this->attributes === null) {
            $this->attributes = array_diff_key(
                $this->getAvailableAttributes(),
                array_flip($this->getConfigExcludedCodes())
            );
        }

        return $this->attributes;
    }

    /**
     * Whether attribute is excluded from MCP tools in configuration
     *
     * @param string $attributeCode
     * @return bool
     */
    public function isExcluded(string $attributeCode): bool
    {
        return in_array($attributeCode, $this->getConfigExcludedCodes(), true);
    }

    /**
     * Get supported attribute by code
     *
     * @param string $attributeCode
     * @return Attribute|null
     */
    public function getAttribute(string $attributeCode): ?Attribute
    {
        return $this->getAttributes()[$attributeCode] ?? null;
    }

    /**
     * Get supported attribute by code or throw an error that explains how to find valid codes
     *
     * @param string $attributeCode
     * @return Attribute
     * @throws \InvalidArgumentException
     */
    public function getAttributeOrFail(string $attributeCode): Attribute
    {
        $attribute = $this->getAttribute($attributeCode);
        if ($attribute === null) {
            throw new \InvalidArgumentException(sprintf(
                'Unknown or unsupported product attribute "%s". Use get_product_attributes to list available codes.',
                $attributeCode
            ));
        }

        return $attribute;
    }

    /**
     * Whether attribute values are option values (select, multiselect, boolean and source-model attributes)
     *
     * @param Attribute $attribute
     * @return bool
     */
    public function hasOptions(Attribute $attribute): bool
    {
        return $attribute->usesSource() || $attribute->getFrontendInput() === self::FRONTEND_INPUT_BOOLEAN;
    }

    /**
     * Whether attribute stores a comma-separated list of option values
     *
     * @param Attribute $attribute
     * @return bool
     */
    public function isMultiselect(Attribute $attribute): bool
    {
        return $attribute->getFrontendInput() === self::FRONTEND_INPUT_MULTISELECT;
    }

    /**
     * Get attribute options as value => label for the given store
     *
     * @param Attribute $attribute
     * @param int $storeId
     * @return array<string, string>
     */
    public function getOptions(Attribute $attribute, int $storeId = 0): array
    {
        if (!$this->hasOptions($attribute)) {
            return [];
        }

        $key = $attribute->getAttributeCode() . ':' . $storeId;
        if (!isset($this->options[$key])) {
            $this->options[$key] = $this->loadOptions($attribute, $storeId);
        }

        return $this->options[$key];
    }

    /**
     * Filter options by SQL LIKE pattern applied to option labels (case-insensitive)
     *
     * @param array $options Option labels keyed by option value
     * @param string $pattern
     * @return array Matching option labels keyed by option value
     */
    public function filterOptionsByLabel(array $options, string $pattern): array
    {
        $regex = '/^' . strtr(preg_quote($pattern, '/'), ['%' => '.*', '_' => '.']) . '$/iu';

        return array_filter($options, fn (string $label) => (bool)preg_match($regex, $label));
    }

    /**
     * Get number of options per attribute code
     *
     * Options stored in eav_attribute_option are counted with one query; options of other
     * source models are counted from the source model.
     *
     * @param Attribute[] $attributes
     * @return array Number of options keyed by attribute code
     */
    public function getOptionCounts(array $attributes): array
    {
        $counts = [];
        $tableAttributeCodes = [];
        foreach ($attributes as $attribute) {
            if (!$this->hasOptions($attribute)) {
                continue;
            }

            if ($this->hasTableOptions($attribute)) {
                $tableAttributeCodes[(int)$attribute->getAttributeId()] = $attribute->getAttributeCode();
                continue;
            }

            $counts[$attribute->getAttributeCode()] = count($this->getOptions($attribute));
        }

        if ($tableAttributeCodes) {
            $connection = $this->resourceConnection->getConnection();
            $select = $connection->select()
                ->from($this->resourceConnection->getTableName(self::OPTION_TABLE), ['attribute_id', 'COUNT(*)'])
                ->where('attribute_id IN (?)', array_keys($tableAttributeCodes))
                ->group('attribute_id');
            $tableCounts = $connection->fetchPairs($select);
            foreach ($tableAttributeCodes as $attributeId => $attributeCode) {
                $counts[$attributeCode] = (int)($tableCounts[$attributeId] ?? 0);
            }
        }

        return $counts;
    }

    /**
     * Get label of a single option value, or the value itself when no option matches
     *
     * @param Attribute $attribute
     * @param string $value
     * @param int $storeId
     * @return string
     */
    public function getOptionLabel(Attribute $attribute, string $value, int $storeId = 0): string
    {
        $options = $this->getOptions($attribute, $storeId);

        return $options[$value] ?? $this->getOptions($attribute)[$value] ?? $value;
    }

    /**
     * Convert stored attribute value to human-readable labels
     *
     * @param Attribute $attribute
     * @param mixed $value
     * @param int $storeId
     * @return mixed
     */
    public function formatValue(Attribute $attribute, mixed $value, int $storeId = 0): mixed
    {
        if ($value === null || $value === '' || !$this->hasOptions($attribute)) {
            return $value;
        }

        if (!$this->isMultiselect($attribute)) {
            return $this->getOptionLabel($attribute, (string)$value, $storeId);
        }

        $labels = array_map(
            fn (string $item) => $this->getOptionLabel($attribute, trim($item), $storeId),
            explode(',', (string)$value)
        );

        return implode(', ', $labels);
    }

    /**
     * Get attribute codes excluded in configuration
     *
     * @return string[]
     */
    private function getConfigExcludedCodes(): array
    {
        if ($this->configExcludedCodes === null) {
            $this->configExcludedCodes = $this->config->getExcludedProductAttributes();
        }

        return $this->configExcludedCodes;
    }

    /**
     * Load options from attribute source model
     *
     * A source model that cannot be created or fails (e.g. it belongs to a removed module) is logged
     * and the attribute is treated as having no options, so other attributes stay available.
     *
     * @param Attribute $attribute
     * @param int $storeId
     * @return array<string, string>
     */
    private function loadOptions(Attribute $attribute, int $storeId): array
    {
        $previousStoreId = $attribute->getStoreId();
        $attribute->setStoreId($storeId);

        try {
            $options = $this->isBooleanWithoutSource($attribute)
                ? $this->booleanSource->getAllOptions()
                : $attribute->getSource()->getAllOptions(false);
        } catch (\Exception | \Error $e) {
            $this->logger->warning(sprintf(
                'Freento_Mcp: cannot load options of product attribute "%s": %s',
                $attribute->getAttributeCode(),
                $e->getMessage()
            ));
            $options = [];
        } finally {
            $attribute->setStoreId($previousStoreId);
        }

        return $this->flattenOptions((array)$options);
    }

    /**
     * Whether attribute options are stored in eav_attribute_option table
     *
     * @param Attribute $attribute
     * @return bool
     */
    private function hasTableOptions(Attribute $attribute): bool
    {
        if ($this->isBooleanWithoutSource($attribute)) {
            return false;
        }

        $sourceModel = (string)$attribute->getSourceModel();

        return $sourceModel === '' || is_a($sourceModel, TableSource::class, true);
    }

    /**
     * Whether attribute is a Yes/No attribute without its own source model
     *
     * @param Attribute $attribute
     * @return bool
     */
    private function isBooleanWithoutSource(Attribute $attribute): bool
    {
        return $attribute->getFrontendInput() === self::FRONTEND_INPUT_BOOLEAN
            && (string)$attribute->getSourceModel() === '';
    }

    /**
     * Flatten source options (including option groups) into value => label pairs
     *
     * @param array $options
     * @return array<string, string>
     */
    private function flattenOptions(array $options): array
    {
        $result = [];
        foreach ($options as $option) {
            if (!is_array($option) || !array_key_exists('value', $option)) {
                continue;
            }

            if (is_array($option['value'])) {
                $result += $this->flattenOptions($option['value']);
                continue;
            }

            $value = (string)$option['value'];
            if ($value === '') {
                continue;
            }

            $result[$value] = (string)($option['label'] ?? $value);
        }

        return $result;
    }
}

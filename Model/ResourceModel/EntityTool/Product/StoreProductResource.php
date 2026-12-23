<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\ResourceModel\EntityTool\Product;

use Freento\Mcp\Model\EntityTool\ListResult;
use Freento\Mcp\Model\EntityTool\Schema;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Framework\DB\Select;

/**
 * Store-scoped product resource
 *
 * Extends ProductResource with store-specific behavior:
 * - Filters products by website via INNER JOIN on catalog_product_website
 * - Reads store-scoped EAV values with IFNULL fallback to default scope
 */
class StoreProductResource extends ProductResource
{
    /**
     * @var int|null
     */
    private ?int $requestedStoreId = null;

    /**
     * Get list of products or aggregated data
     *
     * @param Schema $schema
     * @param array $filters
     * @param int $limit
     * @param int $offset
     * @param string $sortBy
     * @param string $sortDir
     * @param array $aggregations
     * @param array $groupBy
     * @param string[] $outputAttributes Additional attribute codes to return in list mode
     * @return ListResult
     * @throws \InvalidArgumentException
     */
    public function getList(
        Schema $schema,
        array $filters = [],
        int $limit = 0,
        int $offset = 0,
        string $sortBy = '',
        string $sortDir = 'DESC',
        array $aggregations = [],
        array $groupBy = [],
        array $outputAttributes = []
    ): ListResult {
        $this->requestedStoreId = (int)($filters['store_id'] ?? 0);
        unset($filters['store_id']);

        try {
            return parent::getList(
                $schema,
                $filters,
                $limit,
                $offset,
                $sortBy,
                $sortDir,
                $aggregations,
                $groupBy,
                $outputAttributes
            );
        } finally {
            $this->requestedStoreId = null;
        }
    }

    /**
     * @inheritDoc
     */
    protected function applyRequiredJoins(Select $select, Schema $schema, bool $addJoinedFieldsToSelect = true): void
    {
        $this->applyWebsiteJoin($select);
        parent::applyRequiredJoins($select, $schema, $addJoinedFieldsToSelect);
    }

    /**
     * @inheritDoc
     */
    protected function applyFilters(Select $select, Schema $schema, array $arguments): array
    {
        $appliedFilters = parent::applyFilters($select, $schema, $arguments);

        // Website filter is applied at join level via INNER JOIN in applyWebsiteJoin()
        $appliedFilters[] = "store_id: {$this->requestedStoreId}";

        return $appliedFilters;
    }

    /**
     * @inheritDoc
     *
     * Returns the store value with fallback to the default value. The store value is read by a subquery
     * on the unique (link field, attribute_id, store_id) key instead of a join: with joins, the optimizer
     * may combine store-value tables with join buffers, which is slow on non-selective filters.
     * Global attributes have no store values, so their default value is used directly.
     */
    protected function getEavValueColumn(string $attributeCode, string $aliasPrefix = self::EAV_ALIAS_PREFIX): string
    {
        $defaultColumn = parent::getEavValueColumn($attributeCode, $aliasPrefix);
        $attribute = $this->getJoinedAttribute($attributeCode, $aliasPrefix);
        if ($attribute === null || (int)$attribute->getIsGlobal() === ScopedAttributeInterface::SCOPE_GLOBAL) {
            return $defaultColumn;
        }

        return sprintf('IFNULL((%s), %s)', $this->buildStoreValueSubquery($attribute), $defaultColumn);
    }

    /**
     * Build subquery reading the store value of attribute for the current product row
     *
     * The table alias is written without AS: Zend_Db_Select would treat "... AS alias" inside
     * a column expression as a column alias.
     *
     * @param Attribute $attribute
     * @return string
     * @throws \Exception
     */
    private function buildStoreValueSubquery(Attribute $attribute): string
    {
        $table = $this->resourceConnection->getTableName('catalog_product_entity_' . $attribute->getBackendType());
        $linkField = $this->getProductLinkField();

        return sprintf(
            'SELECT store_value.value FROM %s store_value WHERE store_value.%s = main_table.%s'
            . ' AND store_value.attribute_id = %d AND store_value.store_id = %d',
            $this->resourceConnection->getConnection()->quoteIdentifier($table),
            $linkField,
            $linkField,
            (int)$attribute->getAttributeId(),
            (int)$this->requestedStoreId
        );
    }

    /**
     * @inheritDoc
     */
    protected function getValueStoreId(): int
    {
        return (int)$this->requestedStoreId;
    }

    /**
     * Apply website filter join via INNER JOIN on catalog_product_website
     *
     * @param Select $select
     */
    private function applyWebsiteJoin(Select $select): void
    {
        $storeId = $this->requestedStoreId;
        $websiteTable = $this->resourceConnection->getTableName('catalog_product_website');
        $store = $this->resourceConnection->getTableName('store');
        $select->join(['cpw' => $websiteTable], 'main_table.entity_id = cpw.product_id', [])
            ->join(['store' => $store], "store.website_id = cpw.website_id AND store.store_id = $storeId", []);
    }
}

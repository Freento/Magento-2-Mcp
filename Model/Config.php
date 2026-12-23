<?php

declare(strict_types=1);

namespace Freento\Mcp\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

class Config
{
    private const XML_PATH_ANONYMITY_ENABLED = 'freento_mcp/privacy/anonymity_enabled';
    private const XML_PATH_EXCLUDED_PRODUCT_ATTRIBUTES = 'freento_mcp/catalog/excluded_product_attributes';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Check if anonymity mode is enabled
     *
     * @return bool
     */
    public function isAnonymityEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ANONYMITY_ENABLED);
    }

    /**
     * Get product attribute codes excluded from MCP tools
     *
     * @return string[]
     */
    public function getExcludedProductAttributes(): array
    {
        $value = (string)$this->scopeConfig->getValue(self::XML_PATH_EXCLUDED_PRODUCT_ATTRIBUTES);

        return array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}

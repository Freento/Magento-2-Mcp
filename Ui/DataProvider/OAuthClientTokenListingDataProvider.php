<?php

declare(strict_types=1);

namespace Freento\Mcp\Ui\DataProvider;

use Freento\Mcp\Model\OAuth\Token;
use Freento\Mcp\Model\ResourceModel\OAuth\Token\CollectionFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Ui\DataProvider\AbstractDataProvider;

/**
 * Access tokens of one MCP client for the token grid of the client form in admin.
 */
class OAuthClientTokenListingDataProvider extends AbstractDataProvider
{
    private const PROFILE_ID_PARAM = 'profile_id';
    private const ADMIN_USERNAME = 'admin_username';

    /**
     * @param string $name
     * @param string $primaryFieldName
     * @param string $requestFieldName
     * @param CollectionFactory $collectionFactory
     * @param RequestInterface $request
     * @param array $meta
     * @param array $data
     */
    public function __construct(
        $name,
        $primaryFieldName,
        $requestFieldName,
        CollectionFactory $collectionFactory,
        private readonly RequestInterface $request,
        array $meta = [],
        array $data = []
    ) {
        parent::__construct($name, $primaryFieldName, $requestFieldName, $meta, $data);
        $this->collection = $collectionFactory->create()->joinAdminData();
        $this->collection->addFilterToMap(self::ADMIN_USERNAME, 'admin_user.username');
    }

    /**
     * Get tokens of the MCP client given in the request, without their hashes
     *
     * @return array
     */
    public function getData(): array
    {
        $profileId = (int)$this->request->getParam(self::PROFILE_ID_PARAM);
        if (!$profileId) {
            return ['totalRecords' => 0, 'items' => []];
        }

        $collection = $this->getCollection();
        $collection->addFieldToFilter(Token::PROFILE_ID, ['eq' => $profileId]);

        $items = [];
        /** @var Token $token */
        foreach ($collection as $token) {
            $items[] = [
                Token::ENTITY_ID => $token->getId(),
                self::ADMIN_USERNAME => $token->getData(self::ADMIN_USERNAME),
                Token::CREATED_AT => $token->getCreatedAt(),
                Token::LAST_USED_AT => $token->getLastUsedAt(),
            ];
        }

        return ['totalRecords' => $collection->getSize(), 'items' => $items];
    }
}

<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\ResourceModel\OAuth;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class Client extends AbstractDb
{
    private const TABLE_NAME = 'freento_mcp_oauth_client';
    private const ID_FIELD = 'entity_id';

    /**
     * @inheritDoc
     */
    protected function _construct(): void
    {
        $this->_init(self::TABLE_NAME, self::ID_FIELD);
    }

    /**
     * Get by client id
     *
     * @param string $clientId
     * @return array|null
     * @throws LocalizedException
     */
    public function getByClientId(string $clientId): ?array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('client_id = ?', $clientId);

        $result = $connection->fetchRow($select);
        return $result ?: null;
    }

    /**
     * Get by entity id
     *
     * @param int $entityId
     * @return array|null
     * @throws LocalizedException
     */
    public function getByEntityId(int $entityId): ?array
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable())
            ->where('entity_id = ?', $entityId);

        $result = $connection->fetchRow($select);
        return $result ?: null;
    }
}

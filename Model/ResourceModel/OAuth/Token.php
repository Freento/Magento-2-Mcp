<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\ResourceModel\OAuth;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Access tokens of MCP clients: a client may have several, one per person who connected an AI client.
 */
class Token extends AbstractDb
{
    private const TABLE_NAME = 'freento_mcp_oauth_token';
    private const ID_FIELD = 'entity_id';
    private const CLIENT_TABLE_NAME = 'freento_mcp_oauth_client';

    /**
     * @inheritDoc
     */
    protected function _construct(): void
    {
        $this->_init(self::TABLE_NAME, self::ID_FIELD);
    }

    /**
     * Set the last use time of a token to the current time
     *
     * @param int $tokenId
     * @return void
     * @throws LocalizedException
     */
    public function updateLastUsedAt(int $tokenId): void
    {
        $this->getConnection()->update(
            $this->getMainTable(),
            ['last_used_at' => date('Y-m-d H:i:s')],
            [self::ID_FIELD . ' = ?' => $tokenId]
        );
    }

    /**
     * Delete all tokens of an MCP client
     *
     * @param int $profileId
     * @return int
     * @throws LocalizedException
     */
    public function deleteProfileTokens(int $profileId): int
    {
        return $this->getConnection()->delete($this->getMainTable(), ['profile_id = ?' => $profileId]);
    }

    /**
     * Count MCP clients of a role that have at least one token
     *
     * @param int $roleId
     * @return int
     * @throws LocalizedException
     */
    public function countConnectedProfilesByRole(int $roleId): int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from(['token' => $this->getMainTable()], ['COUNT(DISTINCT token.profile_id)'])
            ->join(
                ['client' => $this->getTable(self::CLIENT_TABLE_NAME)],
                'client.entity_id = token.profile_id',
                []
            )
            ->where('client.role_id = ?', $roleId);

        return (int)$connection->fetchOne($select);
    }
}

<?php

declare(strict_types=1);

namespace Freento\Mcp\Model\ResourceModel\OAuth;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * One-time passwords store staff use to authorize an AI client for an MCP client.
 */
class Otp extends AbstractDb
{
    private const TABLE_NAME = 'freento_mcp_oauth_otp';
    private const ID_FIELD = 'entity_id';

    /**
     * @inheritDoc
     */
    protected function _construct(): void
    {
        $this->_init(self::TABLE_NAME, self::ID_FIELD);
    }

    /**
     * Count not expired one-time passwords of an MCP client
     *
     * @param int $clientEntityId
     * @return int
     * @throws LocalizedException
     */
    public function countActive(int $clientEntityId): int
    {
        $connection = $this->getConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), ['COUNT(*)'])
            ->where('client_entity_id = ?', $clientEntityId)
            ->where('expires_at > ?', date('Y-m-d H:i:s'));

        return (int)$connection->fetchOne($select);
    }

    /**
     * Delete a one-time password, reporting whether this call deleted it
     *
     * Two concurrent requests with the same password must not both succeed.
     *
     * @param int $otpId
     * @return bool False when the password was already deleted
     * @throws LocalizedException
     */
    public function deleteIfExists(int $otpId): bool
    {
        return $this->getConnection()->delete($this->getMainTable(), [self::ID_FIELD . ' = ?' => $otpId]) > 0;
    }

    /**
     * Delete expired one-time passwords
     *
     * @return int
     * @throws LocalizedException
     */
    public function deleteExpired(): int
    {
        return $this->getConnection()->delete(
            $this->getMainTable(),
            ['expires_at < ?' => date('Y-m-d H:i:s')]
        );
    }
}

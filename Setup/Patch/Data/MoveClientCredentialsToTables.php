<?php

declare(strict_types=1);

namespace Freento\Mcp\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Moves the single access token and one-time password an MCP client used to hold in its own row
 * into the token and one-time password tables, so the existing connections keep working.
 */
class MoveClientCredentialsToTables implements DataPatchInterface
{
    private const CLIENT_TABLE = 'freento_mcp_oauth_client';
    private const TOKEN_TABLE = 'freento_mcp_oauth_token';
    private const OTP_TABLE = 'freento_mcp_oauth_otp';

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     */
    public function __construct(
        private ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $clientTable = $this->moduleDataSetup->getTable(self::CLIENT_TABLE);

        $clients = $connection->fetchAll(
            $connection->select()
                ->from($clientTable, ['entity_id', 'token_hash', 'otp_hash', 'otp_expires_at', 'admin_user_id'])
                ->where('token_hash IS NOT NULL OR otp_hash IS NOT NULL')
        );

        $tokens = [];
        $otps = [];
        $now = date('Y-m-d H:i:s');
        foreach ($clients as $client) {
            if (!empty($client['token_hash'])) {
                $tokens[] = [
                    'profile_id' => (int)$client['entity_id'],
                    'admin_user_id' => $client['admin_user_id'],
                    'token_hash' => $client['token_hash'],
                ];
            }

            if (!empty($client['otp_hash']) && $client['otp_expires_at'] > $now) {
                $otps[] = [
                    'client_entity_id' => (int)$client['entity_id'],
                    'otp_hash' => $client['otp_hash'],
                    'admin_user_id' => $client['admin_user_id'],
                    'expires_at' => $client['otp_expires_at'],
                ];
            }
        }

        if ($tokens) {
            $connection->insertOnDuplicate(
                $this->moduleDataSetup->getTable(self::TOKEN_TABLE),
                $tokens,
                ['profile_id']
            );
        }

        if ($otps) {
            $connection->insertOnDuplicate(
                $this->moduleDataSetup->getTable(self::OTP_TABLE),
                $otps,
                ['client_entity_id']
            );
        }

        if ($clients) {
            $connection->update(
                $clientTable,
                ['token_hash' => null, 'otp_hash' => null, 'otp_expires_at' => null],
                ['entity_id IN (?)' => array_column($clients, 'entity_id')]
            );
        }

        return $this;
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }
}

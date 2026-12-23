<?php

declare(strict_types=1);

namespace Freento\Mcp\Cron;

use Freento\Mcp\Service\OtpService;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

/**
 * Removes one-time passwords of MCP clients that can no longer be used.
 */
class DeleteExpiredOtps
{
    /**
     * @param OtpService $otpService
     * @param LoggerInterface $logger
     */
    public function __construct(
        private OtpService $otpService,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Delete expired one-time passwords
     *
     * @return void
     */
    public function execute(): void
    {
        try {
            $this->otpService->deleteExpired();
        } catch (LocalizedException $e) {
            $this->logger->error('Freento MCP: deleting expired OTPs failed: ' . $e->getMessage());
        }
    }
}

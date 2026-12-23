<?php
declare(strict_types=1);

namespace Freento\Mcp\Model\Protocol;

use Freento\Mcp\Exception\InvalidRequestException;
use Freento\Mcp\Exception\ParseErrorException;

class JsonRpcParser
{
    /**
     * Parse request
     *
     * @param string $jsonRpcRequest
     * @return array
     * @throws ParseErrorException
     * @throws InvalidRequestException
     */
    public function parse(string $jsonRpcRequest): array
    {
        $data = json_decode($jsonRpcRequest, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new ParseErrorException(__('Invalid JSON'));
        }

        if (!is_array($data) || !is_string($data['method'] ?? null) || !is_array($data['params'] ?? [])) {
            throw new InvalidRequestException(__('Invalid JSON-RPC request'));
        }

        return [
            'id' => $data['id'] ?? null,
            'method' => $data['method'],
            'params' => $data['params'] ?? []
        ];
    }
}

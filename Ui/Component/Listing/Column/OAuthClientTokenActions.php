<?php

declare(strict_types=1);

namespace Freento\Mcp\Ui\Component\Listing\Column;

use Magento\Ui\Component\Listing\Columns\Column;

class OAuthClientTokenActions extends Column
{
    private const TOKEN_COMPONENT =
        'freento_mcp_oauthclient_form.freento_mcp_oauthclient_form.token_section.token_container';

    /**
     * @inheritDoc
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (!isset($dataSource['data']['items'])) {
            return $dataSource;
        }

        foreach ($dataSource['data']['items'] as &$item) {
            $item[$this->getData('name')] = [
                'revoke' => [
                    'callback' => [
                        'provider' => self::TOKEN_COMPONENT,
                        'target' => 'revokeToken',
                    ],
                    'href' => '#',
                    'label' => __('Revoke'),
                    'confirm' => [
                        'title' => __('Revoke Access Token'),
                        'message' => __('The AI client that uses this token will lose access immediately.')
                    ],
                ],
            ];
        }

        return $dataSource;
    }
}

<?php
/*
 * Copyright © Ghost Unicorns snc. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace GhostUnicorns\WebapiLogs\Ui\Component\Control;

use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;

/**
 * "Delete All Logs": asks for confirmation and sends a POST with the form key.
 */
class DeleteAllButton implements ButtonProviderInterface
{
    /**
     * @var AuthorizationInterface
     */
    private $authorization;

    /**
     * @var UrlInterface
     */
    private $urlBuilder;

    /**
     * @var Escaper
     */
    private $escaper;

    /**
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $urlBuilder
     * @param Escaper $escaper
     */
    public function __construct(
        AuthorizationInterface $authorization,
        UrlInterface $urlBuilder,
        Escaper $escaper
    ) {
        $this->authorization = $authorization;
        $this->urlBuilder = $urlBuilder;
        $this->escaper = $escaper;
    }

    /**
     * @return array
     */
    public function getButtonData(): array
    {
        if (!$this->authorization->isAllowed('GhostUnicorns_WebapiLogs::delete')) {
            return [];
        }

        $message = $this->escaper->escapeJs(
            $this->escaper->escapeHtml(__('Delete all Webapi logs? This cannot be undone.'))
        );
        $url = $this->escaper->escapeJs($this->urlBuilder->getUrl('webapi_logs/reports/delete'));

        return [
            'label' => __('Delete All Logs'),
            'class' => 'primary',
            'on_click' => sprintf("deleteConfirm('%s', '%s', {\"data\": {}})", $message, $url),
            'sort_order' => 10,
        ];
    }
}

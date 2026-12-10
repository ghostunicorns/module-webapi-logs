<?php
/*
 * Copyright © Ghost Unicorns snc. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace GhostUnicorns\WebapiLogs\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    /**
     * string
     */
    protected const WEBAPI_LOGS_IS_ENABLED_CONFIG_PATH = 'webapi_logs/log/enabled';


    protected const WEBAPI_LOGS_DISABLED_AJAX_CALLS = 'webapi_logs/log/disable_ajax_calls';

    /**
     * @var string
     */
    protected const WEBAPI_LOGS_GRAPHQL_ENABLED = 'webapi_logs/log/graphql_enabled';
    /**
     * string
     */
    protected const WEBAPI_LOGS_LOG_SECRET_MODE = 'webapi_logs/log/secret_mode';

    /**
     * string
     */
    protected const WEBAPI_LOGS_LOG_SECRET_WORDS = 'webapi_logs/log/secret_words';

    /**
     * string
     */
    protected const WEBAPI_LOGS_LOG_CLEAN_OLDER_THAN_HOURS = 'webapi_logs/log/clean_older_than_hours';

    /**
     * @var string
     */
    protected const WEBAPI_LOGS_LOG_FILTER_REQUEST_PATHS = 'webapi_logs/log/filter_request_paths';

    /**
     * @var string
     */
    protected const WEBAPI_LOGS_LOG_MAX_FIELD_SIZE_KB = 'webapi_logs/log/max_field_size';

    /**
     * Used when the configured size is missing or not positive.
     */
    public const DEFAULT_MAX_FIELD_SIZE_KB = 256;

    /**
     * Upper bound for max_field_size, since the columns are MEDIUMBLOB, at most 16 MB each.
     */
    public const MAX_FIELD_SIZE_KB_LIMIT = 16000;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        ScopeConfigInterface $scopeConfig
    ) {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::WEBAPI_LOGS_IS_ENABLED_CONFIG_PATH,
            ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**
     * GraphQL requests are logged when this and isEnabled() are both on.
     *
     * @return bool
     */
    public function isGraphQlEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::WEBAPI_LOGS_GRAPHQL_ENABLED,
            ScopeInterface::SCOPE_WEBSITE
        );
    }

    public function isAjaxCallsDisabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::WEBAPI_LOGS_DISABLED_AJAX_CALLS,
            ScopeInterface::SCOPE_WEBSITE
        );
    }


    /**
     * @return bool
     */
    public function isSecretMode(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::WEBAPI_LOGS_LOG_SECRET_MODE,
            ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**
     * @return array
     */
    public function getSecrets(): array
    {
        $secrets = (string)$this->scopeConfig->getValue(
            self::WEBAPI_LOGS_LOG_SECRET_WORDS,
            ScopeInterface::SCOPE_WEBSITE
        );
        return array_values(array_filter(array_map('trim', preg_split('/\n|\r\n?/', $secrets) ?: []), 'strlen'));
    }

    /**
     * Largest number of bytes stored for each of the request url, headers and body and the response body.
     *
     * @return int
     */
    public function getMaxFieldSize(): int
    {
        $kilobytes = (int)$this->scopeConfig->getValue(
            self::WEBAPI_LOGS_LOG_MAX_FIELD_SIZE_KB,
            ScopeInterface::SCOPE_WEBSITE
        );
        if ($kilobytes <= 0) {
            $kilobytes = self::DEFAULT_MAX_FIELD_SIZE_KB;
        }
        return min($kilobytes, self::MAX_FIELD_SIZE_KB_LIMIT) * 1024;
    }

    /**
     * @return int
     */
    public function getCleanOlderThanHours(): int
    {
        return (int)$this->scopeConfig->getValue(
            self::WEBAPI_LOGS_LOG_CLEAN_OLDER_THAN_HOURS,
            ScopeInterface::SCOPE_WEBSITE
        );
    }

    /**
     * @return array
     */
    public function getFilterRequestPaths(): array
    {
        $value = $this->scopeConfig->getValue(
            self::WEBAPI_LOGS_LOG_FILTER_REQUEST_PATHS,
            ScopeInterface::SCOPE_WEBSITE
        );
        if ($value == null) {
            return [];
        }
        return preg_split('/\n|\r\n?/', $value);
    }
}

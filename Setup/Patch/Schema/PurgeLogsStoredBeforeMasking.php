<?php
/*
 * Copyright © Ghost Unicorns snc. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace GhostUnicorns\WebapiLogs\Setup\Patch\Schema;

use Magento\Framework\Setup\Patch\SchemaPatchInterface;
use Magento\Framework\Setup\SchemaSetupInterface;

/**
 * Empties the log table once, on the upgrade to 1.4.0.
 *
 * Before 1.4.0 bearer tokens, some passwords and payment data could be stored in clear, and a logged body could
 * carry a script that ran in the admin. None of those rows is kept. A schema patch, not a data patch, because
 * TRUNCATE is DDL and data patches run inside a transaction.
 */
class PurgeLogsStoredBeforeMasking implements SchemaPatchInterface
{
    /**
     * @var SchemaSetupInterface
     */
    private $schemaSetup;

    /**
     * @param SchemaSetupInterface $schemaSetup
     */
    public function __construct(
        SchemaSetupInterface $schemaSetup
    ) {
        $this->schemaSetup = $schemaSetup;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $connection = $this->schemaSetup->getConnection();
        $table = $this->schemaSetup->getTable('webapi_logs');
        if ($connection->isTableExists($table)) {
            $connection->truncateTable($table);
        }

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}

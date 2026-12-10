<?php
/*
 * Copyright © Ghost Unicorns snc. All rights reserved.
 * See LICENSE for license details.
 */

declare(strict_types=1);

namespace GhostUnicorns\WebapiLogs\Model\ResourceModel;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

class LogResourceModel extends AbstractDb
{
    /** @var string */
    const CREATED_AT = 'created_at';

    /** @var string */
    const LOG_ID = 'log_id';

    /**
     * Columns that can hold large values, cut when a row would not fit in one packet.
     */
    private const LARGE_COLUMNS = ['request_url', 'request_headers', 'request_body', 'response_body'];

    /**
     * Rows up to this size are written without asking the server for its packet size.
     */
    private const PACKET_CHECK_THRESHOLD = 524288;

    /**
     * Room left in the packet for the statement itself and the small columns.
     */
    private const PACKET_MARGIN = 65536;

    protected function _construct()
    {
        $this->_init('webapi_logs', 'log_id');
    }

    /**
     * Writes one log row with a single INSERT and no transaction of its own.
     *
     * The row is written after the API call has run. save() wraps the INSERT in a transaction, and when the
     * connection dropped during the write, for a row larger than max_allowed_packet or a server timeout, the
     * adapter was left inside a transaction that no longer existed on the server, and its destructor added a
     * fatal error to the API response.
     *
     * @param array $row Column name => value
     * @return void
     */
    public function insertRow(array $row): void
    {
        $connection = $this->getConnection();
        $connection->insert($this->getMainTable(), $this->fitToPacket($connection, $row));
    }

    /**
     * Cuts the large columns so that the INSERT fits in the server's max_allowed_packet.
     *
     * @param AdapterInterface $connection
     * @param array $row
     * @return array
     */
    private function fitToPacket(AdapterInterface $connection, array $row): array
    {
        $size = 0;
        foreach ($row as $value) {
            $size += strlen((string)$value);
        }
        if ($size <= self::PACKET_CHECK_THRESHOLD) {
            return $row;
        }

        $packet = (int)$connection->fetchOne('SELECT @@max_allowed_packet');
        // Values are escaped into the statement, and escaping can double every byte.
        $budget = intdiv($packet - self::PACKET_MARGIN, 2);
        if ($packet <= 0 || $size <= $budget) {
            return $row;
        }

        $large = [];
        foreach (self::LARGE_COLUMNS as $column) {
            if (isset($row[$column])) {
                $large[$column] = strlen((string)$row[$column]);
            }
        }
        $budget -= $size - array_sum($large);

        // Share what is left equally; a column shorter than its share leaves the rest to the others.
        asort($large);
        $remaining = count($large);
        foreach ($large as $column => $length) {
            $share = $remaining > 0 ? intdiv(max($budget, 0), $remaining) : 0;
            if ($length > $share) {
                $marker = sprintf("\n[truncated to fit max_allowed_packet: %d bytes in total]", $length);
                $row[$column] = substr((string)$row[$column], 0, max($share - strlen($marker), 0)) . $marker;
            }
            $budget -= strlen((string)$row[$column]);
            $remaining--;
        }

        return $row;
    }
}

<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\OrderPickupReminder\Model\ResourceModel;

use Exception;
use FeWeDev\Base\Variables;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Sales\Model\Order;

/**
 * Reads the orders that wait for pickup, and stores the sent mails and the pickups.
 */
class Pickup
{
    public const REMINDED_AT = 'reminded_at';

    public const EXPIRED_AT = 'expired_at';

    public const PICKED_UP_AT = 'picked_up_at';

    private const TABLE = 'infrangible_order_pickup_reminder';

    /** States whose orders get no mail. */
    private const EXCLUDED_STATES = [Order::STATE_CANCELED, Order::STATE_CLOSED, Order::STATE_HOLDED];

    /**
     * @param ResourceConnection $resourceConnection
     * @param Variables $variables
     */
    public function __construct(
        protected ResourceConnection $resourceConnection,
        protected Variables $variables
    ) {
    }

    /**
     * Returns the time of the last shipment of the next orders that wait for pickup and did not get the mail yet.
     *
     * @param int $storeId
     * @param string[] $shippingMethods
     * @param string $from
     * @param string $shippedUntil
     * @param string $column time of the mail
     * @param int $afterOrderId
     * @param int $limit
     *
     * @return array
     * @phpstan-return array<int, string> time by order ID
     */
    public function getWaitingOrders(
        int $storeId,
        array $shippingMethods,
        string $from,
        string $shippedUntil,
        string $column,
        int $afterOrderId,
        int $limit
    ): array {
        $connection = $this->getConnection();

        $select = $connection->select();

        $select->from(['sales_order' => $this->getSalesTable('sales_order')], ['entity_id']);
        $select->join(
            ['shipment' => $this->getSalesTable('sales_shipment')],
            'shipment.order_id = sales_order.entity_id',
            ['ready_at' => 'MAX(shipment.created_at)']
        );
        $select->joinLeft(
            ['pickup' => $this->getSalesTable(self::TABLE)],
            'pickup.order_id = sales_order.entity_id',
            []
        );
        $select->where('sales_order.entity_id > ?', $afterOrderId);
        $select->where('sales_order.store_id = ?', $storeId);
        $select->where('sales_order.created_at >= ?', $from);
        $select->where('sales_order.shipping_method IN (?)', $shippingMethods);
        $select->where('sales_order.state NOT IN (?)', self::EXCLUDED_STATES);
        $select->where('pickup.picked_up_at IS NULL');
        $select->where('pickup.expired_at IS NULL');
        $select->where(sprintf('pickup.%s IS NULL', $column));
        $select->group('sales_order.entity_id');
        $select->having('MAX(shipment.created_at) <= ?', $shippedUntil);
        $select->order('sales_order.entity_id ASC');
        $select->limit($limit);

        $orders = [];

        foreach ($connection->fetchPairs($select) as $orderId => $readyAt) {
            $orders[ $this->variables->intValue($orderId) ] = $this->variables->stringValueOrDefault($readyAt);
        }

        return $orders;
    }

    /**
     * Stores the current time for an order, if the action succeeds.
     *
     * The time is written first and only kept if the mail was sent, so that a mail whose time cannot be stored is not
     * sent again and again.
     *
     * @param int $orderId
     * @param string $column one of the constants
     * @param callable|null $action
     *
     * @phpstan-param (callable(): void)|null $action
     *
     * @return void
     * @throws Exception
     */
    public function mark(int $orderId, string $column, ?callable $action = null): void
    {
        $connection = $this->getConnection();

        $connection->beginTransaction();

        try {
            $connection->insertOnDuplicate(
                $this->getSalesTable(self::TABLE),
                ['order_id' => $orderId, $column => gmdate('Y-m-d H:i:s')],
                [$column]
            );

            if ($action !== null) {
                $action();
            }

            $connection->commit();
        } catch (Exception $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    /**
     * Tells whether an order was picked up.
     *
     * @param int $orderId
     *
     * @return bool
     */
    public function isPickedUp(int $orderId): bool
    {
        $connection = $this->getConnection();

        $select = $connection->select();

        $select->from($this->getSalesTable(self::TABLE), [self::PICKED_UP_AT]);
        $select->where('order_id = ?', $orderId);

        return $this->variables->stringValueOrDefault($connection->fetchOne($select)) !== '';
    }

    /**
     * Returns the pickup location of an order. Shops without the inventory of Magento have none.
     *
     * @param int $orderId
     *
     * @return array
     * @phpstan-return array<string, string> name, email, street, postcode and city; empty without pickup location
     */
    public function getLocation(int $orderId): array
    {
        $connection = $this->getConnection();
        $locationTable = $this->getSalesTable('inventory_pickup_location_order');

        if (! $connection->isTableExists($locationTable)) {
            return [];
        }

        $select = $connection->select();

        $select->from($locationTable, ['pickup_location_code']);
        $select->where('order_id = ?', $orderId);

        $locationCode = $this->variables->stringValueOrDefault($connection->fetchOne($select));

        // the sources can be in another database than the orders
        $connection = $this->resourceConnection->getConnection();

        $select = $connection->select();

        $select->from(
            $this->resourceConnection->getTableName('inventory_source'),
            ['name', 'email', 'street', 'postcode', 'city']
        );
        $select->where('source_code = ?', $locationCode);

        $location = $connection->fetchRow($select);

        return is_array($location) ? array_map($this->variables->stringValueOrDefault(...), $location) : [];
    }

    /**
     * Returns the name of a table of the orders.
     *
     * @param string $name
     *
     * @return string
     */
    private function getSalesTable(string $name): string
    {
        return $this->resourceConnection->getTableName($name, 'sales');
    }

    /**
     * Returns the connection of the orders.
     *
     * @return AdapterInterface
     */
    private function getConnection(): AdapterInterface
    {
        return $this->resourceConnection->getConnection('sales');
    }
}

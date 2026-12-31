<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\OrderPickupReminder\Model;

use Exception;
use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Order as OrderHelper;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * Adds comments to orders that are not visible to the customer.
 */
class Comment
{
    /**
     * @param OrderHelper $orderHelper
     * @param LoggerInterface $logging
     * @param Variables $variables
     */
    public function __construct(
        protected OrderHelper $orderHelper,
        protected LoggerInterface $logging,
        protected Variables $variables
    ) {
    }

    /**
     * Adds a comment. An error is only logged, as the comment only informs about something that is done.
     *
     * @param Order $order
     * @param string $text
     *
     * @return void
     */
    public function add(Order $order, string $text): void
    {
        try {
            $this->orderHelper->saveOrderHistory(
                $this->orderHelper->createOrderHistoryModel(
                    $text,
                    $this->variables->stringValue($order->getStatus()),
                    $order,
                    true
                )
            );
        } catch (Exception $exception) {
            $this->logging->error(
                sprintf(
                    'Could not add the comment to the order: %s because: %s',
                    $this->variables->stringValue($order->getIncrementId()),
                    $exception->getMessage()
                )
            );
        }
    }
}

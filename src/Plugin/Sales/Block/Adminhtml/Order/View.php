<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\OrderPickupReminder\Plugin\Sales\Block\Adminhtml\Order;

use FeWeDev\Base\Variables;
use Infrangible\OrderPickupReminder\Controller\Adminhtml\Order\PickedUp;
use Infrangible\OrderPickupReminder\Helper\Data;
use Infrangible\OrderPickupReminder\Model\ResourceModel\Pickup;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\View\LayoutInterface;

/**
 * Adds the button for the pickup to orders that wait for it.
 */
class View
{
    /**
     * @param Data $reminderHelper
     * @param Pickup $pickupResource
     * @param AuthorizationInterface $authorization
     * @param Escaper $escaper
     * @param Variables $variables
     */
    public function __construct(
        protected Data $reminderHelper,
        protected Pickup $pickupResource,
        protected AuthorizationInterface $authorization,
        protected Escaper $escaper,
        protected Variables $variables
    ) {
    }

    /**
     * Adds the button before the layout places the buttons.
     *
     * @param \Magento\Sales\Block\Adminhtml\Order\View $subject
     * @param LayoutInterface $layout
     *
     * @return void
     * @noinspection PhpUnusedParameterInspection
     */
    public function beforeSetLayout(
        \Magento\Sales\Block\Adminhtml\Order\View $subject,
        LayoutInterface $layout
    ): void {
        $order = $subject->getOrder();
        $orderId = $this->variables->intValue($order->getId());
        $storeId = (int)$this->variables->stringValueOrDefault($order->getStoreId());

        if (! $this->reminderHelper->isEnabled($storeId) ||
            ! $this->authorization->isAllowed(PickedUp::ADMIN_RESOURCE) ||
            ! in_array($order->getShippingMethod(), $this->reminderHelper->getShippingMethods($storeId), true) ||
            ! $order->hasShipments() || $order->isCanceled() || $this->pickupResource->isPickedUp($orderId)) {
            return;
        }

        $subject->addButton(
            'infrangible_order_picked_up',
            [
                'label'   => __('Picked Up'),
                'onclick' => sprintf(
                    "confirmSetLocation('%s', '%s')",
                    $this->variables->stringValueOrDefault(
                        $this->escaper->escapeJs(__('Did the customer pick up the order?')->render())
                    ),
                    $subject->getUrl('infrangible_orderpickupreminder/order/pickedUp', ['order_id' => $orderId])
                )
            ]
        );
    }
}

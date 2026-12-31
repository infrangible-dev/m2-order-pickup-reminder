<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\OrderPickupReminder\Controller\Adminhtml\Order;

use Exception;
use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Order as OrderHelper;
use Infrangible\OrderPickupReminder\Model\Comment;
use Infrangible\OrderPickupReminder\Model\ResourceModel\Pickup;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Framework\App\Action\HttpGetActionInterface;

/**
 * Marks an order as picked up and returns to it.
 */
class PickedUp extends Action implements HttpGetActionInterface
{
    /** @var string */
    public const ADMIN_RESOURCE = 'Infrangible_OrderPickupReminder::picked_up';

    /**
     * @param Context $context
     * @param OrderHelper $orderHelper
     * @param Pickup $pickupResource
     * @param Comment $comment
     * @param Variables $variables
     */
    public function __construct(
        Context $context,
        protected OrderHelper $orderHelper,
        protected Pickup $pickupResource,
        protected Comment $comment,
        protected Variables $variables
    ) {
        parent::__construct($context);
    }

    /**
     * Marks the order.
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        $orderId = (int)$this->variables->stringValueOrDefault($this->getRequest()->getParam('order_id', 0));
        $order = $this->orderHelper->loadOrder($orderId);

        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultRedirectFactory->create();

        if (! $order->getId()) {
            $this->messageManager->addErrorMessage(__('This order no longer exists.')->render());

            return $resultRedirect->setPath('sales/order/index');
        }

        try {
            $this->pickupResource->mark($orderId, Pickup::PICKED_UP_AT);

            $this->comment->add($order, __('The customer picked up the order.')->render());

            $this->messageManager->addSuccessMessage(__('The order was marked as picked up.')->render());
        } catch (Exception $exception) {
            $this->messageManager->addErrorMessage(
                __('The order could not be marked as picked up: %1', $exception->getMessage())->render()
            );
        }

        return $resultRedirect->setPath('sales/order/view', ['order_id' => $orderId]);
    }
}

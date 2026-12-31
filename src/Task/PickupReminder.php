<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\OrderPickupReminder\Task;

use Exception;
use FeWeDev\Base\Variables;
use Infrangible\Core\Helper\Order as OrderHelper;
use Infrangible\Core\Helper\Registry;
use Infrangible\Core\Helper\Stores;
use Infrangible\OrderPickupReminder\Helper\Data;
use Infrangible\OrderPickupReminder\Model\Comment;
use Infrangible\OrderPickupReminder\Model\Mail;
use Infrangible\OrderPickupReminder\Model\ResourceModel\Pickup;
use Infrangible\SimpleMail\Model\MailFactory;
use Infrangible\Task\Helper\Data as TaskHelper;
use Infrangible\Task\Model\ResourceModel\RunFactory as RunResourceFactory;
use Infrangible\Task\Model\RunFactory;
use Infrangible\Task\Task\Base;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\Store;
use Psr\Log\LoggerInterface;

/**
 * Reminds customers of orders that wait for pickup, and reports the ones that were not picked up in time.
 *
 * Runs for all stores (admin store) or for the store of the run. In test mode, it only logs the mails.
 */
class PickupReminder extends Base
{
    private const BATCH_SIZE = 100;

    private const SECONDS_PER_DAY = 86400;

    /** @var bool */
    private bool $emptyRun = true;

    /**
     * @var int[]
     */
    private array $testedOrderIds = [];

    /**
     * @param File $file
     * @param Registry $registryHelper
     * @param TaskHelper $helper
     * @param LoggerInterface $logging
     * @param DirectoryList $directoryList
     * @param RunFactory $runFactory
     * @param RunResourceFactory $runResourceFactory
     * @param MailFactory $mailFactory
     * @param Variables $variables
     * @param Stores $storeHelper
     * @param OrderHelper $orderHelper
     * @param Data $reminderHelper
     * @param Pickup $pickupResource
     * @param Mail $mail
     * @param Comment $comment
     * @param Emulation $appEmulation
     */
    public function __construct(
        File $file,
        Registry $registryHelper,
        TaskHelper $helper,
        LoggerInterface $logging,
        DirectoryList $directoryList,
        RunFactory $runFactory,
        RunResourceFactory $runResourceFactory,
        MailFactory $mailFactory,
        protected Variables $variables,
        protected Stores $storeHelper,
        protected OrderHelper $orderHelper,
        protected Data $reminderHelper,
        protected Pickup $pickupResource,
        protected Mail $mail,
        protected Comment $comment,
        protected Emulation $appEmulation
    ) {
        parent::__construct(
            $file,
            $registryHelper,
            $helper,
            $logging,
            $directoryList,
            $runFactory,
            $runResourceFactory,
            $mailFactory
        );
    }

    /**
     * Ends the store emulation of the console, which would keep the mails from using the language of their store.
     *
     * @return void
     */
    protected function prepare(): void
    {
        $this->emptyRun = true;
        $this->testedOrderIds = [];

        $this->appEmulation->stopEnvironmentEmulation();
    }

    /**
     * Sends the mails of the stores.
     *
     * @return bool false if a mail could not be sent or the settings of a store are incomplete
     * @throws NoSuchEntityException
     */
    protected function runTask(): bool
    {
        $result = true;

        foreach ($this->getStoreIds() as $storeId) {
            $result = $this->processStore($storeId) && $result;
        }

        return $result;
    }

    /**
     * Does nothing after the run.
     *
     * @param bool $success
     *
     * @return void
     */
    protected function dismantle(bool $success): void // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock
    {
        // every mail is finished when it is sent, there is nothing to clean up
    }

    /**
     * Tells whether no mail was due.
     *
     * @return bool
     */
    public function isEmptyRun(): bool
    {
        return $this->emptyRun;
    }

    /**
     * Returns the IDs of the stores of the run.
     *
     * @return int[]
     * @throws NoSuchEntityException
     */
    private function getStoreIds(): array
    {
        if ($this->getStoreCode() !== 'admin') {
            return [$this->variables->intValue($this->storeHelper->getStore($this->getStoreCode())->getId())];
        }

        return array_map(
            fn (Store $store): int => $this->variables->intValue($store->getId()),
            array_values($this->storeHelper->getStores())
        );
    }

    /**
     * Sends the mails of a store.
     *
     * @param int $storeId
     *
     * @return bool
     */
    private function processStore(int $storeId): bool
    {
        if (! $this->reminderHelper->isEnabled($storeId)) {
            $this->logging->debug(sprintf('Pickup reminders are disabled in the store with ID: %d', $storeId));

            return true;
        }

        if (! $this->reminderHelper->isMailEnabled($storeId)) {
            $this->logging->error(
                sprintf('Magento is set to send no mails in the store with ID: %d, so nobody is reminded', $storeId)
            );

            return false;
        }

        $from = $this->reminderHelper->getOrdersFrom($storeId);
        $shippingMethods = $this->reminderHelper->getShippingMethods($storeId);

        if ($from === null || $shippingMethods === []) {
            $this->logging->error(
                sprintf(
                    'The pickup reminders of the store with ID: %d need the date of the first orders and a shipping ' .
                    'method',
                    $storeId
                )
            );

            return false;
        }

        // the expired orders come first, so that nobody gets both mails in the same run
        $result = $this->processStage($storeId, Data::STAGE_EXPIRED, Pickup::EXPIRED_AT, $shippingMethods, $from);

        return $this->processStage($storeId, Data::STAGE_REMINDER, Pickup::REMINDED_AT, $shippingMethods, $from) &&
            $result;
    }

    /**
     * Sends the mails of a stage in a store.
     *
     * @param int $storeId
     * @param string $stage
     * @param string $column
     * @param string[] $shippingMethods
     * @param string $from
     *
     * @return bool
     */
    private function processStage(
        int $storeId,
        string $stage,
        string $column,
        array $shippingMethods,
        string $from
    ): bool {
        $days = $this->reminderHelper->getDays($stage, $storeId);

        if ($days <= 0) {
            $this->logging->debug(sprintf('The stage: %s is disabled in the store with ID: %d', $stage, $storeId));

            return true;
        }

        $result = true;
        $orderId = 0;

        do {
            $orders = $this->pickupResource->getWaitingOrders(
                $storeId,
                $shippingMethods,
                $from,
                gmdate('Y-m-d H:i:s', time() - $days * self::SECONDS_PER_DAY),
                $column,
                $orderId,
                self::BATCH_SIZE
            );

            foreach ($orders as $orderId => $readyAt) {
                $result = $this->processOrder($orderId, $stage, $column, $readyAt) && $result;
            }
        } while (count($orders) === self::BATCH_SIZE);

        return $result;
    }

    /**
     * Sends the mails of an order.
     *
     * @param int $orderId
     * @param string $stage
     * @param string $column
     * @param string $readyAt
     *
     * @return bool false if a mail could not be sent
     */
    private function processOrder(int $orderId, string $stage, string $column, string $readyAt): bool
    {
        $this->emptyRun = false;

        $order = $this->orderHelper->loadOrder($orderId);
        $number = $this->variables->stringValue($order->getIncrementId());

        if ($this->isTest()) {
            // a real run remembers the mails, so an order with an expired pickup gets no reminder afterwards
            if (in_array($orderId, $this->testedOrderIds, true)) {
                return true;
            }

            $this->testedOrderIds[] = $orderId;

            $this->logging->info(sprintf('Would send the mail: %s of the order: %s', $stage, $number));

            return true;
        }

        try {
            $this->pickupResource->mark(
                $orderId,
                $column,
                function () use ($order, $stage, $readyAt): void {
                    $this->mail->send($order, $stage, $readyAt);
                }
            );
        } catch (Exception $exception) {
            $this->logging->error(
                sprintf(
                    'Could not send the mail: %s of the order: %s because: %s',
                    $stage,
                    $number,
                    $exception->getMessage()
                )
            );

            return false;
        }

        $this->logging->info(sprintf('Sent the mail: %s of the order: %s', $stage, $number));

        $this->comment->add(
            $order,
            $stage === Data::STAGE_EXPIRED ?
                __('The order was not picked up in time. The customer was informed by mail.')->render() :
                __('The customer was reminded of the pickup by mail.')->render()
        );

        return true;
    }
}
